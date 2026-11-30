<?php

namespace App\Http\Requests\Records;

use App\Models\Medicine;
use App\Models\PatientPrescription;
use Illuminate\Validation\Rule;

/**
 * Saving a prescription draft (or saving and finalizing it: action=final). This checks that every value is of the right kind and from the known
 * lists; whether a prescription is COMPLETE enough to be final is decided by PrescriptionService, so the rule lives in one place.
 */
class PrescriptionRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        $rx = $this->route('prescription');

        return $this->user()->can('managePrescriptions', $this->patient())
            && ($rx === null || $this->user()->can('modifyRecord', [$this->patient(), $rx]));
    }

    protected function prepareForValidation(): void
    {
        $this->forceOwnDoctor();
        $this->merge(['save_template_shared' => $this->boolean('save_template_shared'), 'save_template_name' => trim((string) preg_replace('/\s+/u', ' ', (string) $this->input('save_template_name'))) ?: null]);
    }

    public function wantsFinal(): bool
    {
        return $this->input('action') === 'final';
    }

    public function rules(): array
    {
        $keys = fn (string $k) => Rule::in(array_keys((array) config('prescribing.'.$k)));

        return [
            'action' => ['nullable', Rule::in(['draft', 'final'])],
            // "also save these medicines as a template": generic content only, private unless shared
            'save_template_name' => ['nullable', 'string', 'max:100'],
            'save_template_shared' => ['boolean'],
            'prescribed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'advice' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:'.(int) config('prescribing.max_items')],
            'items.*' => ['array'],
            'items.*.medicine_id' => ['nullable', 'integer', org_exists('medicines')],
            'items.*.drug' => ['nullable', 'string', 'max:150'],
            'items.*.strength' => ['nullable', 'string', 'max:60'],
            'items.*.dosage_form' => ['nullable', $keys('dosage_forms')],
            'items.*.route' => ['nullable', $keys('routes')],
            'items.*.dose_amount' => ['nullable', 'numeric', 'gt:0', 'max:9999'],
            'items.*.dose_unit' => ['nullable', $keys('units')],
            'items.*.dosage' => ['nullable', 'string', 'max:100'],
            'items.*.frequency_code' => ['nullable', $keys('frequencies')],
            'items.*.frequency_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
            'items.*.sched_morning' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'items.*.sched_afternoon' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'items.*.sched_night' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'items.*.frequency' => ['nullable', 'string', 'max:100'],
            'items.*.timing' => ['nullable', $keys('timings')],
            'items.*.duration_value' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'items.*.duration_unit' => ['nullable', $keys('duration_units')],
            'items.*.duration' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'items.*.quantity_unit' => ['nullable', $keys('units')],
            'items.*.refills' => ['nullable', 'integer', 'min:0', 'max:12'],
            'items.*.start_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:prescribed_on'],
            'items.*.instructions' => ['nullable', 'string', 'max:255'],
            'items.*.notes' => ['nullable', 'string', 'max:2000'],
        ] + $this->doctorAndVisitRules();
    }

    /** A medicine that has been deactivated can no longer be chosen (it may stay on a draft that already had it). */
    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if ($this->filled('save_template_name') && \App\Models\PrescriptionTemplate::query()->where('user_id', $this->user()->id)->whereRaw('lower(name) = ?', [mb_strtolower((string) $this->input('save_template_name'))])->exists()) {
                $v->errors()->add('save_template_name', __('You already have a template called ":v1". Choose another name.', ['v1' => $this->input('save_template_name')]));

                return;
            }
            $current = $this->route('prescription') instanceof PatientPrescription ? $this->route('prescription')->items()->pluck('medicine_id')->filter()->all() : [];
            foreach ((array) $this->input('items', []) as $n => $row) {
                $id = $row['medicine_id'] ?? null;
                if (filled($id) && ! in_array((int) $id, $current, true) && Medicine::query()->whereKey($id)->where('is_active', false)->exists()) {
                    $v->errors()->add('items.'.$n.'.medicine_id', __('That medicine is no longer in use. Choose another or type the name.'));
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'items.required' => __('Add at least one medicine.'), 'items.min' => __('Add at least one medicine.'),
            'prescribed_on.before_or_equal' => 'The date cannot be in the future.',
            'items.*.start_date.after_or_equal' => __('The start date cannot be before the prescription date.'),
        ];
    }

    public function attributes(): array
    {
        return ['items.*.dose_amount' => __('dose'), 'items.*.quantity' => __('quantity'), 'items.*.duration_value' => __('duration'), 'items.*.frequency_hours' => __('hours between doses'), 'items.*.refills' => __('refills')];
    }
}
