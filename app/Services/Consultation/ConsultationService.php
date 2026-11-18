<?php

namespace App\Services\Consultation;

use App\Enums\ConsultationStatus;
use App\Enums\Specialty;
use App\Models\FollowUp;
use App\Models\Organization;
use App\Models\PatientPrescription;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitConsultation;
use App\Services\FollowUpService;
use App\Services\SpecialtyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The rules of the consultation engine: which specialties a visit can be documented for, saving a draft or finalizing, reopening, and the
 * follow-up that a template's follow-up date creates. The content rules (fields, ranges, required) come from the template via
 * ConsultationValidator; the people rules (who may see or change) live in VisitConsultationPolicy.
 */
class ConsultationService
{
    public function __construct(
        private readonly ConsultationTemplates $templates,
        private readonly SpecialtyService $specialties,
        private readonly FollowUpService $followUps,
    ) {}

    /** The template for a specialty key from a URL, or null when that is not a usable module for the signed-in clinic (callers answer 404). */
    public function templateFor(string $specialty): ?ConsultationTemplate
    {
        $key = Specialty::tryFrom($specialty);
        if ($key === null || ! $this->specialties->allowsCurrent($key)) {
            return null;
        }

        return $this->templates->find($key);
    }

    public function templates(): ConsultationTemplates
    {
        return $this->templates;
    }

    /**
     * What the panel on the visit page shows: one row per specialty the clinic has enabled and that has a template, with the
     * consultation already started for this visit (if any). Empty for people who may not read consultations.
     *
     * @return list<array{specialty: Specialty, template: ConsultationTemplate, consultation: ?VisitConsultation, can_manage: bool}>
     */
    public function panel(Visit $visit, User $user): array
    {
        if (! $user->can('consultations.view') || ! $user->can('view', $visit)) {
            return [];
        }
        $organization = Organization::query()->find($visit->organization_id);
        if ($organization === null) {
            return [];
        }

        $existing = VisitConsultation::query()->where('visit_id', $visit->id)->get()->keyBy('specialty');
        $rows = [];
        foreach ($this->specialties->enabledFor($organization) as $specialty) {
            $template = $this->templates->find($specialty);
            if ($template === null) {
                continue;
            }
            $rows[] = [
                'specialty' => $specialty, 'template' => $template, 'consultation' => $existing->get($specialty->value),
                'can_manage' => $user->can('consultations.manage') && $user->can('update', $visit),
            ];
        }

        return $rows;
    }

    public function find(Visit $visit, Specialty $specialty): ?VisitConsultation
    {
        return VisitConsultation::query()->where('visit_id', $visit->id)->where('specialty', $specialty->value)->first();
    }

    /** The visit's prescriptions (Phase 4 records, reused as they are). */
    public function prescriptions(Visit $visit)
    {
        return PatientPrescription::query()->where('visit_id', $visit->id)->withCount('items')->latest('prescribed_on')->latest('id')->get();
    }

    /**
     * Save the consultation as a draft, or finalize it. A final consultation is read-only until it is reopened.
     *
     * @param  array<string, mixed>  $data  validated and normalized by ConsultationValidator
     * @return array{consultation: VisitConsultation, follow_up: ?string} follow_up: created | updated | skipped | null
     *
     * @throws ValidationException when the consultation is already final
     */
    public function save(Visit $visit, ConsultationTemplate $template, array $data, bool $final, User $user): array
    {
        return DB::transaction(function () use ($visit, $template, $data, $final, $user) {
            // Lock the visit first so two people opening the same consultation cannot both create it (unique visit + specialty).
            Visit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $consultation = VisitConsultation::query()->where('visit_id', $visit->id)->where('specialty', $template->specialty->value)->lockForUpdate()->first();

            if ($consultation?->isFinal()) {
                throw ValidationException::withMessages(['consultation' => __('This consultation is final. Reopen it to change it.')]);
            }

            $consultation ??= (new VisitConsultation)->belongToVisit($visit);
            $consultation->fill([
                'specialty' => $template->specialty->value, 'template_key' => $template->key(), 'template_version' => $template->version(),
                'data' => $data,
            ]);
            if ($final) {
                $consultation->status = ConsultationStatus::Final;
                $consultation->finalized_at = now();
                $consultation->finalized_by = $user->id;
            } else {
                $consultation->status = ConsultationStatus::Draft;
            }
            $consultation->save();

            $followUp = $final ? $this->syncFollowUp($consultation, $template, $visit, $user) : null;

            return ['consultation' => $consultation, 'follow_up' => $followUp];
        });
    }

    /** Make a final consultation editable again (audited as "reopened"). */
    public function reopen(VisitConsultation $consultation): VisitConsultation
    {
        return DB::transaction(function () use ($consultation) {
            $locked = VisitConsultation::query()->whereKey($consultation->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isFinal()) {
                throw ValidationException::withMessages(['consultation' => __('This consultation is already a draft.')]);
            }
            $locked->forceFill(['status' => ConsultationStatus::Draft, 'finalized_at' => null, 'finalized_by' => null])->save();

            return $locked;
        });
    }

    /**
     * A template field marked creates_follow_up turns its date into a follow-up through the existing follow-up service (never a second
     * mechanism). Finalizing again after a reopen moves a still-open follow-up instead of creating another.
     */
    private function syncFollowUp(VisitConsultation $consultation, ConsultationTemplate $template, Visit $visit, User $user): ?string
    {
        $key = collect($template->fields())->filter(fn ($f) => ! empty($f['creates_follow_up']))->keys()->first();
        $date = $key !== null ? ($consultation->data[$key] ?? null) : null;
        if ($date === null) {
            return null;
        }
        if (! $user->can('followups.manage')) {
            return 'skipped';
        }

        $existing = $consultation->follow_up_id ? FollowUp::query()->find($consultation->follow_up_id) : null;
        if ($existing !== null) {
            if ($existing->status->isOpen() && $existing->follow_up_date->toDateString() !== $date) {
                $this->followUps->update($existing, ['follow_up_date' => $date, 'reason' => $existing->reason]);

                return 'updated';
            }

            return null;
        }

        $reason = 'Follow-up: '.Str::limit((string) ($consultation->data['diagnosis'] ?? $consultation->data['complaint'] ?? 'after consultation'), 150, '');
        $followUp = $this->followUps->create([
            'patient_id' => $visit->patient_id, 'visit_id' => $visit->id, 'doctor_id' => $visit->doctor_id,
            'branch_id' => $visit->branch_id, 'organization_id' => $visit->organization_id,
            'follow_up_date' => $date, 'reason' => $reason,
        ]);
        $consultation->forceFill(['follow_up_id' => $followUp->id])->saveQuietly();

        return 'created';
    }
}
