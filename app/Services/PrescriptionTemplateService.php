<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\PatientPrescriptionItem;
use App\Models\PrescriptionTemplate;
use App\Models\User;

/**
 * Saved prescriptions and "repeat the last one". Both only PRE-FILL the new-prescription form: nothing is saved, dispensed or billed until the doctor
 * reviews the lines and saves. Patient-specific content (the start date and internal notes) is never copied into a template.
 */
class PrescriptionTemplateService
{
    /** Line fields a template never keeps: they belong to one patient. */
    private const NOT_TEMPLATED = ['start_date', 'notes'];

    public function create(PatientPrescription $rx, User $owner, string $name, bool $shared): PrescriptionTemplate
    {
        $items = $rx->items->map(fn ($i) => collect($i->only(PatientPrescriptionItem::SNAPSHOT))->except(self::NOT_TEMPLATED)->all())->values()->all();
        $t = new PrescriptionTemplate(['name' => trim($name), 'shared' => $shared, 'diagnosis' => $rx->diagnosis, 'advice' => $rx->advice, 'items' => $items]);
        $t->forceFill(['user_id' => $owner->id])->save();

        return $t;
    }

    /**
     * The lines to pre-fill the form with. A medicine that has since been switched off or removed from the list keeps its typed name but loses its link,
     * so the form never points at something a doctor can no longer choose.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function prefill(array $items): array
    {
        $active = Medicine::query()->active()->whereIn('id', collect($items)->pluck('medicine_id')->filter())->pluck('id')->all();
        $max = (int) config('prescribing.max_items');

        return collect($items)->take($max)->map(function (array $row) use ($active) {
            $row = collect($row)->except(self::NOT_TEMPLATED)->all();
            if (! empty($row['medicine_id']) && ! in_array((int) $row['medicine_id'], $active, true)) {
                $row['medicine_id'] = null;
            }

            return $row;
        })->values()->all();
    }

    /** The patient's latest issued (final or since-corrected) prescription, or null. */
    public function lastIssued(Patient $patient): ?PatientPrescription
    {
        return PatientPrescription::query()->where('patient_id', $patient->id)->whereIn('status', [PatientPrescription::FINAL, PatientPrescription::SUPERSEDED])
            ->latest('prescribed_on')->latest('id')->with('items')->first();
    }

    /** @return array{items: list<array<string, mixed>>, diagnosis: ?string, advice: ?string} */
    public function fromPrescription(PatientPrescription $rx): array
    {
        return ['items' => $this->prefill($rx->items->map(fn ($i) => $i->only(PatientPrescriptionItem::SNAPSHOT))->all()), 'diagnosis' => $rx->diagnosis, 'advice' => $rx->advice];
    }
}
