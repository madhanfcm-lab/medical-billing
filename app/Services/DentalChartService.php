<?php

namespace App\Services;

use App\Enums\DentalCondition;
use App\Enums\DentalStatus;
use App\Models\DentalFinding;
use App\Models\DentalPlanItem;
use App\Models\Patient;
use App\Support\DentalNotation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The tooth chart. Nothing is stored as "chart state": the chart is derived from the append-only findings
 * (newest non-voided finding of a tooth = its current condition) and from the treatment plan procedures.
 */
class DentalChartService
{
    /**
     * Everything the chart screen needs, one entry per FDI tooth number.
     *
     * @return array<string, array<string, mixed>>
     */
    public function chart(Patient $patient): array
    {
        $findings = DentalFinding::query()->where('patient_id', $patient->id)->with(['doctor:id,name', 'creator:id,name'])
            ->orderByDesc('recorded_on')->orderByDesc('id')->get()->groupBy('tooth');

        $items = DentalPlanItem::query()->where('patient_id', $patient->id)->notCancelled()->with(['plan:id,title', 'doctor:id,name', 'invoice:id,status,invoice_number'])
            ->orderBy('id')->get();
        $byTooth = [];
        foreach ($items as $item) {
            foreach ($item->teeth ?? [] as $t) {
                $byTooth[(string) $t][] = $item;
            }
        }

        $out = [];
        foreach (DentalNotation::all() as $tooth) {
            $history = $findings->get($tooth, collect());
            $current = $history->first(fn (DentalFinding $f) => ! $f->isVoided());
            $treatments = collect($byTooth[$tooth] ?? []);

            $out[$tooth] = [
                'tooth' => $tooth,
                'name' => DentalNotation::name($tooth),
                'primary' => DentalNotation::isPrimary($tooth),
                'condition' => $current?->condition->value,
                'condition_label' => $current?->condition->label(),
                'color' => $current?->condition->color() ?? '#ffffff',
                'absent' => (bool) $current?->condition->isAbsent(),
                'planned' => $treatments->filter(fn ($i) => $i->status->isOpen())->count(),
                'done' => $treatments->where('status', DentalStatus::Completed)->count(),
                'history' => $history->map(fn (DentalFinding $f) => [
                    'date' => format_date($f->recorded_on), 'condition' => $f->condition->label(), 'surfaces' => $f->surfaces,
                    'notes' => $f->notes, 'by' => $f->doctor?->name ?? $f->creator?->name, 'voided' => $f->isVoided(), 'void_reason' => $f->void_reason,
                    'id' => $f->id,
                ])->values()->all(),
                'treatments' => $treatments->map(fn (DentalPlanItem $i) => [
                    'id' => $i->id, 'plan_id' => $i->dental_plan_id, 'plan' => $i->plan?->title, 'description' => $i->description, 'status' => $i->status->label(),
                    'badge' => $i->status->badge(), 'date' => format_date($i->completed_on ?? $i->planned_date), 'doctor' => $i->doctor?->name,
                    'billed' => $i->isBilled(),
                ])->values()->all(),
            ];
        }

        return $out;
    }

    /** Teeth with a current condition other than healthy, for the summary list. @param  array<string, array<string, mixed>>  $chart */
    public function summary(array $chart): array
    {
        return collect($chart)->filter(fn ($t) => $t['condition'] !== null && $t['condition'] !== DentalCondition::Healthy->value)
            ->sortKeys()->values()->all();
    }

    /**
     * Record a finding on a tooth. The newest finding becomes the tooth's current condition (e.g. "missing" after an
     * extraction, "implant" later); the older ones stay in its history.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(Patient $patient, array $data): DentalFinding
    {
        if (! DentalNotation::isValid((string) ($data['tooth'] ?? ''))) {
            throw ValidationException::withMessages(['tooth' => __('Choose a valid tooth (FDI number).')]);
        }

        return DB::transaction(function () use ($patient, $data) {
            $finding = new DentalFinding([
                'patient_id' => $patient->id,
                'doctor_id' => $data['doctor_id'] ?? Auth::user()?->doctorProfile?->id,
                'visit_id' => $data['visit_id'] ?? null,
                'tooth' => (string) $data['tooth'],
                'condition' => $data['condition'],
                'surfaces' => $this->surfaces($data['surfaces'] ?? null),
                'notes' => $data['notes'] ?? null,
                'recorded_on' => $data['recorded_on'] ?? today()->toDateString(),
            ]);
            $finding->organization_id = $patient->organization_id;
            $finding->branch_id = $patient->branch_id;
            $finding->save();

            return $finding;
        });
    }

    /** Correct a mistake: the entry stays in the history, struck through, with who voided it and why. */
    public function void(DentalFinding $finding, string $reason): DentalFinding
    {
        return DB::transaction(function () use ($finding, $reason) {
            $locked = DentalFinding::query()->whereKey($finding->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('This entry is already voided.')]);
            }
            $locked->forceFill(['voided_at' => now(), 'voided_by' => Auth::id(), 'void_reason' => $reason])->save();

            return $locked;
        });
    }

    /** "MOD" from ['O','M','D'] in canonical order, or null. */
    private function surfaces(mixed $input): ?string
    {
        $set = collect(is_array($input) ? $input : str_split((string) $input))->map(fn ($s) => strtoupper((string) $s))
            ->filter(fn ($s) => array_key_exists($s, DentalNotation::SURFACES))->unique();
        $ordered = collect(array_keys(DentalNotation::SURFACES))->filter(fn ($s) => $set->contains($s))->implode('');

        return $ordered === '' ? null : $ordered;
    }
}
