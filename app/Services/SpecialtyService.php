<?php

namespace App\Services;

use App\Contracts\AppliesSpecialtyPresets;
use App\Enums\Specialty;
use App\Models\Organization;
use App\Models\OrganizationSpecialty;
use App\Models\PlatformActivity;
use App\Support\CurrentBranch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Which specialties a clinic has, and whether a specialty module is reachable for it (docs/transformation/PLAN.md 5 and 5.1).
 *
 * The gating rule: a LEGACY module (today only Dental) is available when it is enabled for the organization OR the
 * organization's state is "unconfigured" or "pending_review". So gating only ever restricts organizations that a super
 * admin has confirmed; nothing an existing clinic uses is hidden before review. New modules are gated normally.
 */
class SpecialtyService
{
    public const STATE_UNCONFIGURED = 'unconfigured';

    public const STATE_PENDING = 'pending_review';

    public const STATE_CONFIRMED = 'confirmed';

    /** Same lists as the backfill migration 2027_01_02_100002 (a test keeps them identical). */
    public const DENTAL_TERMS = ['dental', 'dentist', 'orthodont', 'endodont', 'periodont', 'prosthodont', 'pedodont', 'oral', 'maxillofacial', 'implant', 'tooth', 'teeth'];

    public const SERVICE_EXTRA_TERMS = ['root canal', 'scaling', 'extraction', 'crown', 'denture', 'braces', 'aligner'];

    public const DENTAL_RECORD_TABLES = ['dental_findings', 'dental_plans', 'dental_notes', 'dental_attachments'];

    /** Words in a doctor's free-text specialization that hint at another specialty (a suggestion only, nothing is auto-enabled). */
    private const HINTS = [
        'physiotherapy' => ['physio'],
        'eye_care' => ['eye', 'ophthal', 'optom'],
        'dermatology' => ['derma', 'skin'],
        'ent' => ['otolaryn', ' ent', 'ent '],
        'orthopaedics' => ['orthopaed', 'orthoped'],
        'paediatrics' => ['paediat', 'pediat'],
        'gynaecology' => ['gynae', 'gynec', 'obstet'],
        'general_medicine' => ['physician', 'general medicine', 'general practi', 'mbbs'],
    ];

    /** @var array<int, array<string, bool>> enabled rows per organization, for the life of this instance */
    private array $rows = [];

    // ---- gating -------------------------------------------------------------------------------------------------

    public function stateOf(Organization|int|null $organization): string
    {
        $org = $this->org($organization);

        return $org?->specialtyState() ?? self::STATE_UNCONFIGURED;
    }

    /** True when the specialty has an enabled row for the organization. */
    public function isEnabled(Organization|int $organization, Specialty $specialty): bool
    {
        return $this->enabledMap($organization)[$specialty->value] ?? false;
    }

    /** Is this specialty's module reachable for the organization (the gating rule above)? */
    public function allows(Organization|int|null $organization, Specialty|string $specialty): bool
    {
        $specialty = $this->specialty($specialty);
        if ($organization === null) {
            return $specialty->isLegacy();   // scripts: nothing to gate by, keep what always existed
        }
        if ($this->isEnabled($organization, $specialty)) {
            return true;
        }

        return $specialty->isLegacy() && in_array($this->stateOf($organization), [self::STATE_UNCONFIGURED, self::STATE_PENDING], true);
    }

    /** The same rule for the organization of the signed-in person (web or API). */
    public function allowsCurrent(Specialty|string $specialty): bool
    {
        return $this->allows($this->currentOrganizationId(), $specialty);
    }

    public function currentOrganizationId(): ?int
    {
        return app(CurrentBranch::class)->filterOrganizationId() ?? auth()->user()?->organization_id;
    }

    /** @return Collection<int, Specialty> the enabled specialties, primary first */
    public function enabledFor(Organization $organization): Collection
    {
        $primary = $organization->primary_specialty;

        return collect($this->enabledMap($organization))->filter()->keys()
            ->map(fn (string $v) => Specialty::tryFrom($v))->filter()->values()
            ->sortBy(fn (Specialty $s) => $s->value === $primary ? 0 : 1)->values();
    }

    // ---- changes ------------------------------------------------------------------------------------------------

    /**
     * The super admin's explicit choice: which specialties are enabled and which one is primary. It confirms the
     * organization. Disabling Dental is refused while any dental record exists (it would orphan clinical history).
     *
     * @param  list<string>  $enabled
     */
    public function update(Organization $organization, array $enabled, string $primary, string $source = 'manual'): void
    {
        $enabledSet = collect($enabled)->map(fn ($v) => Specialty::tryFrom((string) $v))->filter()->unique()->values();
        $primarySpecialty = Specialty::tryFrom($primary);
        if ($primarySpecialty === null || ! $enabledSet->contains($primarySpecialty)) {
            throw ValidationException::withMessages(['primary_specialty' => __('The main specialty must be one of the enabled specialties.')]);
        }

        DB::transaction(function () use ($organization, $enabledSet, $primarySpecialty, $source) {
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($locked);

            if (! $enabledSet->contains(Specialty::Dental) && ($count = $this->dentalRecordCount($locked)) > 0) {
                throw ValidationException::withMessages(['specialties' => __('Dental cannot be switched off: this clinic has :n dental records. Switching it off would orphan its clinical history.', ['n' => number_format($count)])]);
            }

            foreach (Specialty::cases() as $s) {
                $row = OrganizationSpecialty::query()->where('organization_id', $locked->id)->where('specialty', $s->value)->first();
                $on = $enabledSet->contains($s);
                if ($row) {
                    $row->update(['is_enabled' => $on, 'changed_by' => auth()->id()] + ($on !== $row->is_enabled ? ['source' => $source] : []));
                } elseif ($on) {
                    OrganizationSpecialty::create(['organization_id' => $locked->id, 'specialty' => $s->value, 'is_enabled' => true, 'source' => $source, 'changed_by' => auth()->id()]);
                }
            }
            $locked->forceFill(['primary_specialty' => $primarySpecialty->value, 'specialty_state' => self::STATE_CONFIRMED])->save();
            $this->forget($locked);

            PlatformActivity::record('specialties_changed', "Specialties for {$locked->name}: ".$enabledSet->map->label()->implode(', ').' (main: '.$primarySpecialty->label().')', $locked, $before, $this->snapshot($locked));
        });
        $organization->refresh();
    }

    /**
     * Review action for a "pending_review" organization (PLAN 5.1):
     *  keep_dental     confirm General Medicine and keep Dental
     *  disable_dental  confirm General Medicine and switch Dental off (refused if any dental record exists)
     *  other           confirm another specialty (Dental stays unless $disableDental, which is refused with records)
     */
    public function review(Organization $organization, string $action, ?Specialty $other = null, bool $disableDental = false): void
    {
        if ($organization->specialtyState() !== self::STATE_PENDING) {
            throw ValidationException::withMessages(['action' => __('This clinic is not waiting for a specialty review.')]);
        }

        $primary = match ($action) {
            'keep_dental', 'disable_dental' => Specialty::GeneralMedicine,
            'other' => $other ?? throw ValidationException::withMessages(['specialty' => __('Choose a specialty.')]),
            default => throw ValidationException::withMessages(['action' => __('Unknown review action.')]),
        };
        $dropDental = $action === 'disable_dental' || ($action === 'other' && $disableDental);

        $enabled = $this->enabledFor($organization)->map->value->push($primary->value);
        if ($dropDental) {
            $enabled = $enabled->reject(fn ($v) => $v === Specialty::Dental->value);
        } elseif (! $enabled->contains(Specialty::Dental->value) && $primary !== Specialty::Dental && $this->isLegacyOpen($organization)) {
            $enabled->push(Specialty::Dental->value);   // never hide on a review that did not say so
        }

        $this->update($organization, $enabled->unique()->values()->all(), $primary->value, 'review');
    }

    /** A clinic created with (or set up for) a specialty: confirmed straight away, presets applied through the contract. */
    public function assign(Organization $organization, Specialty $specialty, string $source = 'create'): void
    {
        DB::transaction(function () use ($organization, $specialty, $source) {
            $row = OrganizationSpecialty::query()->where('organization_id', $organization->id)->where('specialty', $specialty->value)->first();
            if ($row) {
                $row->update(['is_enabled' => true, 'changed_by' => auth()->id()]);
            } else {
                OrganizationSpecialty::create(['organization_id' => $organization->id, 'specialty' => $specialty->value, 'is_enabled' => true, 'source' => $source, 'changed_by' => auth()->id()]);
            }
            $organization->forceFill(['primary_specialty' => $specialty->value, 'specialty_state' => self::STATE_CONFIRMED])->save();
            $this->forget($organization);
            $this->presets()->apply($organization, $specialty);
        });
    }

    // ---- evidence and review ------------------------------------------------------------------------------------

    public function dentalRecordCount(Organization|int $organization): int
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;
        $total = 0;
        foreach (self::DENTAL_RECORD_TABLES as $table) {
            $total += Schema::hasTable($table) ? DB::table($table)->where('organization_id', $id)->count() : 0;
        }

        return $total;
    }

    /**
     * What the review screen and the report show for one organization.
     *
     * @return array{dental_records: int, dental_doctors: int, dental_departments: int, dental_services: int, dental_treatments: int, doctors: int, departments: int, services: int, patients: int, invoices: int, hints: list<string>}
     */
    public function evidence(Organization|int $organization): array
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;
        $count = fn (string $table) => Schema::hasTable($table) ? DB::table($table)->where('organization_id', $id)->count() : 0;
        $matching = function (string $table, array $columns, array $terms) use ($id) {
            if (! Schema::hasTable($table)) {
                return 0;
            }

            return DB::table($table)->where('organization_id', $id)->where(function ($q) use ($columns, $terms) {
                foreach ($columns as $c) {
                    foreach ($terms as $t) {
                        $q->orWhereRaw('LOWER('.$c.') LIKE ?', ['%'.$t.'%']);
                    }
                }
            })->count();
        };

        $hints = [];
        if (Schema::hasTable('doctors')) {
            $specializations = DB::table('doctors')->where('organization_id', $id)->whereNotNull('specialization')->pluck('specialization')->map(fn ($s) => ' '.mb_strtolower((string) $s).' ');
            foreach (self::HINTS as $key => $words) {
                if ($specializations->contains(fn ($s) => collect($words)->contains(fn ($w) => str_contains($s, $w)))) {
                    $hints[] = $key;
                }
            }
        }

        return [
            'dental_records' => $this->dentalRecordCount($id),
            'dental_doctors' => $matching('doctors', ['specialization'], self::DENTAL_TERMS),
            'dental_departments' => $matching('departments', ['name'], self::DENTAL_TERMS),
            'dental_services' => $matching('services', ['name', 'category'], array_merge(self::DENTAL_TERMS, self::SERVICE_EXTRA_TERMS)),
            'dental_treatments' => $matching('website_treatments', ['title', 'category'], self::DENTAL_TERMS),
            'doctors' => $count('doctors'), 'departments' => $count('departments'), 'services' => $count('services'),
            'patients' => $count('patients'), 'invoices' => $count('invoices'),
            'hints' => $hints,
        ];
    }

    /** @return Collection<int, Organization> */
    public function pendingReview(): Collection
    {
        return Organization::query()->where('specialty_state', self::STATE_PENDING)->orderBy('id')->get();
    }

    public function pendingReviewCount(): int
    {
        return Organization::query()->where('specialty_state', self::STATE_PENDING)->count();
    }

    // ---- internals ----------------------------------------------------------------------------------------------

    private function isLegacyOpen(Organization $organization): bool
    {
        return in_array($organization->specialtyState(), [self::STATE_UNCONFIGURED, self::STATE_PENDING], true);
    }

    private function presets(): AppliesSpecialtyPresets
    {
        return app()->bound(AppliesSpecialtyPresets::class) ? app(AppliesSpecialtyPresets::class) : new NoSpecialtyPresets;
    }

    private function specialty(Specialty|string $specialty): Specialty
    {
        return $specialty instanceof Specialty ? $specialty : Specialty::from($specialty);
    }

    private function org(Organization|int|null $organization): ?Organization
    {
        return $organization instanceof Organization || $organization === null ? $organization : Organization::query()->find($organization);
    }

    /** @return array<string, bool> specialty value => enabled */
    private function enabledMap(Organization|int $organization): array
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;

        return $this->rows[$id] ??= OrganizationSpecialty::query()->where('organization_id', $id)->pluck('is_enabled', 'specialty')->map(fn ($v) => (bool) $v)->all();
    }

    private function forget(Organization $organization): void
    {
        unset($this->rows[$organization->id]);
    }

    /** @return array<string, mixed> */
    private function snapshot(Organization $organization): array
    {
        return [
            'specialty_state' => $organization->specialty_state, 'primary_specialty' => $organization->primary_specialty,
            'enabled' => OrganizationSpecialty::query()->where('organization_id', $organization->id)->where('is_enabled', true)->orderBy('specialty')->pluck('specialty')->all(),
        ];
    }
}
