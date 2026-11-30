<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\PatientPrescriptionItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The life of a prescription: draft -> final -> (superseded by a corrected version). It RECORDS the doctor's decisions and nothing else:
 * no step here reads or changes stock, creates an invoice or a medicine sale, or suggests a dose. Dispensing and billing are separate actions.
 *
 *  - A draft can be saved, edited, finalized or discarded.
 *  - A final prescription is immutable (also enforced by the models). A correction copies it into a new linked draft (version + 1);
 *    when that draft is finalized the original is marked superseded and stays on record, unchanged, with its full audit history.
 *  - Every step is one transaction with its audit entry.
 */
class PrescriptionService
{
    /** @param  array<string, mixed>  $data  header fields (prescribed_on, doctor_id, visit_id, diagnosis, advice) plus `items` */
    public function save(Patient $patient, ?PatientPrescription $rx, array $data, bool $finalize = false): PatientPrescription
    {
        $items = $this->cleanItems($data['items'] ?? []);
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('Add at least one medicine.')]);
        }
        if ($finalize) {
            $this->assertComplete($items);
        }

        return DB::transaction(function () use ($patient, $rx, $data, $items, $finalize) {
            $isNew = $rx === null;
            if (! $isNew) {
                $rx = $this->lock($rx);
                $this->assertDraft($rx);
            }
            $rx ??= (new PatientPrescription)->belongToPatient($patient);
            $before = $isNew ? null : $this->snapshot($rx->loadMissing('items'));

            $rx->fill(array_diff_key($data, ['items' => 1]));
            if ($isNew) {
                $rx->status = PatientPrescription::DRAFT;
            }
            $rx->save();
            $rx->items()->delete();   // a draft's lines are replaced as a set; a final prescription never reaches this point
            $rx->items()->createMany($items);
            $rx->unsetRelation('items');

            $after = $this->snapshot($rx);
            if ($isNew) {
                $this->audit($rx, 'created', null, $after);
            } elseif ($before !== $after) {
                $this->audit($rx, 'updated', $before, $after);
            }

            return $finalize ? $this->applyFinalize($rx) : $rx;
        });
    }

    /** Finalize a saved draft: it is checked for completeness, locked, and (if it is a correction) its predecessor is marked superseded. */
    public function finalize(PatientPrescription $rx): PatientPrescription
    {
        return DB::transaction(function () use ($rx) {
            $rx = $this->lock($rx);
            $this->assertDraft($rx);
            $rx->load('items');
            $this->assertComplete($rx->items->map(fn ($i) => $i->only(PatientPrescriptionItem::SNAPSHOT))->all());

            return $this->applyFinalize($rx);
        });
    }

    /**
     * Correct a final prescription: a new draft (version + 1) copied from it and linked to it. The original is not touched until the
     * correction is finalized. Asking again while a correction draft is open returns that draft instead of making another.
     */
    public function startCorrection(PatientPrescription $rx, string $reason): PatientPrescription
    {
        return DB::transaction(function () use ($rx, $reason) {
            $original = $this->lock($rx);
            if (! $original->isFinal()) {
                throw ValidationException::withMessages(['prescription' => $original->isSuperseded()
                    ? __('This prescription has already been corrected. Correct the newest version.') : __('A draft can simply be edited.')]);
            }
            $this->assertNotDispensed($original);
            $open = PatientPrescription::query()->where('supersedes_id', $original->id)->where('status', PatientPrescription::DRAFT)->first();
            if ($open !== null) {
                return $open;
            }

            $original->load('items');
            $copy = (new PatientPrescription)->belongToPatient($original->patient()->firstOrFail());
            $copy->fill(['visit_id' => $original->visit_id, 'doctor_id' => $original->doctor_id, 'prescribed_on' => today()->toDateString(), 'diagnosis' => $original->diagnosis, 'advice' => $original->advice]);
            $copy->forceFill(['status' => PatientPrescription::DRAFT, 'version' => $original->version + 1, 'supersedes_id' => $original->id, 'correction_reason' => $reason]);
            $copy->save();
            $copy->items()->createMany($original->items->map(fn ($i) => ['position' => $i->position] + $i->only(PatientPrescriptionItem::SNAPSHOT))->all());
            $copy->unsetRelation('items');

            $this->audit($copy, 'correction started', ['corrects' => $original->id, 'version' => $original->version], ['version' => $copy->version, 'reason' => $reason] + $this->snapshot($copy));

            return $copy;
        });
    }

    /** Only a draft can be discarded (a correction draft too: the original stays as it is). A final prescription is never deleted. */
    public function discard(PatientPrescription $rx): void
    {
        DB::transaction(function () use ($rx) {
            $rx = $this->lock($rx);
            $this->assertDraft($rx);
            $this->audit($rx, 'deleted', $this->snapshot($rx->loadMissing('items')), null);
            $rx->delete();
        });
    }

    /** Handing a prescription to a patient is a disclosure of health information: print/PDF opens are audited. */
    public function auditPrint(PatientPrescription $rx): void
    {
        $this->audit($rx, 'printed', null, ['status' => $rx->status, 'version' => $rx->version]);
    }

    // ───────── internals ─────────

    private function applyFinalize(PatientPrescription $rx): PatientPrescription
    {
        if ($rx->supersedes_id !== null) {
            $parent = PatientPrescription::query()->whereKey($rx->supersedes_id)->lockForUpdate()->first();
            if ($parent === null || ! $parent->isFinal()) {
                throw ValidationException::withMessages(['prescription' => __('The prescription this corrects has already been replaced or removed.')]);
            }
            $this->assertNotDispensed($parent);
            $parent->forceFill(['status' => PatientPrescription::SUPERSEDED, 'superseded_at' => now()])->save();
            $this->audit($parent, 'superseded', ['status' => PatientPrescription::FINAL], ['status' => PatientPrescription::SUPERSEDED, 'replaced_by' => $rx->id, 'version' => $rx->version]);
        }

        $rx->forceFill(['status' => PatientPrescription::FINAL, 'finalized_at' => now(), 'finalized_by' => Auth::id()])->save();
        $this->audit($rx, 'finalized', null, ['version' => $rx->version, 'supersedes' => $rx->supersedes_id] + $this->snapshot($rx->loadMissing('items')));

        return $rx;
    }

    /** Medicine already handed over on a prescription is a fact: such a prescription is not replaced. The doctor writes a new one for anything further. */
    private function assertNotDispensed(PatientPrescription $rx): void
    {
        if ($rx->dispensings()->exists()) {
            throw ValidationException::withMessages(['prescription' => __('Medicines have already been dispensed on this prescription, so it can no longer be corrected. Write a new prescription for any change.')]);
        }
    }

    private function lock(PatientPrescription $rx): PatientPrescription
    {
        return PatientPrescription::query()->whereKey($rx->getKey())->lockForUpdate()->firstOrFail();
    }

    private function assertDraft(PatientPrescription $rx): void
    {
        if (! $rx->isDraft()) {
            throw ValidationException::withMessages(['prescription' => __('This prescription is final and cannot be changed. Start a correction to change it.')]);
        }
    }

    /**
     * What a prescription must say before it is final: for every medicine, the dose, the frequency, the duration (not for "as needed" or a single
     * dose) and, for an injection, the route. A draft may be incomplete.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function assertComplete(array $items): void
    {
        $errors = [];
        foreach (array_values($items) as $n => $item) {
            $label = __('Medicine :v1 (:v2)', ['v1' => $n + 1, 'v2' => $item['drug'] ?? '']);
            $code = $item['frequency_code'] ?? null;
            $problems = [];
            if (blank($item['dose_amount'] ?? null) && blank($item['dosage'] ?? null)) {
                $problems[] = __('the dose');
            }
            if ($code === null && blank($item['frequency'] ?? null)) {
                $problems[] = __('how often');
            }
            if ($code === 'q_hours' && blank($item['frequency_hours'] ?? null)) {
                $problems[] = __('the number of hours between doses');
            }
            if ($code === 'schedule' && ((float) ($item['sched_morning'] ?? 0)) + ((float) ($item['sched_afternoon'] ?? 0)) + ((float) ($item['sched_night'] ?? 0)) <= 0) {
                $problems[] = __('the morning / afternoon / night doses');
            }
            if (! in_array($code, (array) config('prescribing.no_duration_frequencies'), true) && blank($item['duration_value'] ?? null) && blank($item['duration'] ?? null)) {
                $problems[] = __('for how long');
            }
            if (in_array($item['dosage_form'] ?? null, (array) config('prescribing.injectable_forms'), true) && blank($item['route'] ?? null)) {
                $problems[] = __('the route of the injection');
            }
            if ($problems !== []) {
                $errors['items.'.$n] = $label.': '.__('please state').' '.implode(', ', $problems).'.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Rows from the form -> lines to store. Blank rows are dropped. A catalogue medicine fills what the doctor left empty (name, strength,
     * form, route, unit); then the readable text columns are composed from the structured values, so old screens and prints show the same words.
     *
     * @return list<array<string, mixed>>
     */
    public function cleanItems(mixed $rows): array
    {
        $result = [];
        $position = 0;
        foreach (array_values((array) $rows) as $row) {
            $row = (array) $row;
            $medicine = filled($row['medicine_id'] ?? null) ? Medicine::query()->find($row['medicine_id']) : null;
            $drug = $this->blank($row['drug'] ?? null) ?? $medicine?->displayName();
            if ($drug === null) {
                continue;
            }

            $item = [
                'position' => ++$position, 'medicine_id' => $medicine?->id, 'drug' => $drug,
                'strength' => $this->blank($row['strength'] ?? null) ?? $medicine?->strength,
                'dosage_form' => $this->blank($row['dosage_form'] ?? null) ?? $medicine?->dosage_form,
                'route' => $this->blank($row['route'] ?? null) ?? $medicine?->route,
                'dose_amount' => $this->number($row['dose_amount'] ?? null), 'dose_unit' => $this->blank($row['dose_unit'] ?? null) ?? ($medicine?->unit),
                'dosage' => $this->blank($row['dosage'] ?? null),
                'frequency_code' => $this->blank($row['frequency_code'] ?? null), 'frequency_hours' => $this->integer($row['frequency_hours'] ?? null),
                'sched_morning' => $this->number($row['sched_morning'] ?? null), 'sched_afternoon' => $this->number($row['sched_afternoon'] ?? null), 'sched_night' => $this->number($row['sched_night'] ?? null),
                'frequency' => $this->blank($row['frequency'] ?? null), 'timing' => $this->blank($row['timing'] ?? null),
                'duration_value' => $this->integer($row['duration_value'] ?? null), 'duration_unit' => $this->blank($row['duration_unit'] ?? null),
                'duration' => $this->blank($row['duration'] ?? null),
                'quantity' => $this->number($row['quantity'] ?? null), 'quantity_unit' => $this->blank($row['quantity_unit'] ?? null) ?? ($medicine?->unit),
                'refills' => $this->integer($row['refills'] ?? null), 'start_date' => $this->blank($row['start_date'] ?? null),
                'instructions' => $this->blank($row['instructions'] ?? null), 'notes' => $this->blank($row['notes'] ?? null),
            ];

            // Only one description of the frequency is kept: the one the chosen code needs.
            if ($item['frequency_code'] !== 'q_hours') {
                $item['frequency_hours'] = null;
            }
            if ($item['frequency_code'] !== 'schedule') {
                $item['sched_morning'] = $item['sched_afternoon'] = $item['sched_night'] = null;
            }
            $item['dosage'] = $this->composeDose($item);
            $item['frequency'] = $this->composeFrequency($item);
            $item['duration'] = $this->composeDuration($item);
            $result[] = $item;
        }

        return $result;
    }

    /** @param  array<string, mixed>  $i */
    private function composeDose(array $i): ?string
    {
        if ($i['dose_amount'] === null) {
            return $i['dosage'];
        }
        $unit = $i['dose_unit'] ? (config('prescribing.units.'.$i['dose_unit']) ?? $i['dose_unit']) : null;

        return trim($this->plain($i['dose_amount']).($unit ? ' '.$unit : ''));
    }

    /** @param  array<string, mixed>  $i */
    private function composeFrequency(array $i): ?string
    {
        $code = $i['frequency_code'];
        if ($code === null) {
            return $i['frequency'];
        }

        return match ($code) {
            'q_hours' => $i['frequency_hours'] ? 'Every '.$i['frequency_hours'].' hours' : 'Every N hours',
            'schedule' => $this->plain((float) $i['sched_morning']).'-'.$this->plain((float) $i['sched_afternoon']).'-'.$this->plain((float) $i['sched_night']).' (morning-afternoon-night)',
            'other' => $i['frequency'],
            default => (string) (config('prescribing.frequencies.'.$code) ?? $i['frequency']),
        };
    }

    /** @param  array<string, mixed>  $i */
    private function composeDuration(array $i): ?string
    {
        if ($i['duration_value'] === null) {
            return $i['duration'];
        }
        $unit = ['days' => ['day', 'days'], 'weeks' => ['week', 'weeks'], 'months' => ['month', 'months']][$i['duration_unit'] ?? 'days'] ?? ['day', 'days'];

        return $i['duration_value'].' '.$unit[$i['duration_value'] === 1 ? 0 : 1];
    }

    private function plain(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    private function blank(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : (is_scalar($v) ? trim((string) $v) : '');

        return $v === '' ? null : $v;
    }

    private function number(mixed $v): ?float
    {
        $v = $this->blank($v);

        return $v === null || ! is_numeric($v) ? null : (float) $v;   // an empty box is "not given", never zero
    }

    private function integer(mixed $v): ?int
    {
        $v = $this->blank($v);

        return $v === null || ! is_numeric($v) ? null : (int) $v;
    }

    /** @return array<string, mixed> */
    private function snapshot(PatientPrescription $rx): array
    {
        return [
            'status' => $rx->status, 'prescribed_on' => $rx->prescribed_on?->toDateString(), 'diagnosis' => $rx->diagnosis, 'advice' => $rx->advice,
            'visit_id' => $rx->visit_id, 'doctor_id' => $rx->doctor_id, 'items' => $rx->itemsSnapshot(),
        ];
    }

    private function audit(PatientPrescription $rx, string $event, ?array $old, ?array $new): void
    {
        $alias = $rx->getMorphClass();
        $label = $rx->auditLabel().($rx->version > 1 ? ' (version '.$rx->version.')' : '');
        $type = ActivityLog::types()[$alias] ?? $alias;

        ActivityLog::create([
            'user_id' => Auth::id(), 'event' => $event, 'subject_type' => $alias, 'subject_id' => $rx->getKey(), 'subject_label' => mb_substr($label, 0, 150),
            'description' => "{$type} {$label} {$event}", 'old_values' => $old, 'new_values' => $new,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'impersonated_by' => request()->hasSession() ? request()->session()->get('impersonator_id') : null,
            'created_at' => now(), 'branch_id' => $rx->branch_id, 'organization_id' => $rx->organization_id,
        ]);
    }
}
