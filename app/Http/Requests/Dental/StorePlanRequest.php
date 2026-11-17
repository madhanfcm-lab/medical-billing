<?php

namespace App\Http\Requests\Dental;

class StorePlanRequest extends DentalRequest
{
    protected function prepareForValidation(): void
    {
        $this->blankToNull(['doctor_id', 'start_date', 'target_date', 'diagnosis', 'notes']);
        $blank = fn ($v) => $v === null || $v === '';
        $this->merge(['items' => collect($this->input('items', []))->filter(fn ($i) => is_array($i))->map(fn ($i) => array_merge($i, [
            'discount_amount' => $blank($i['discount_amount'] ?? null) ? 0 : $i['discount_amount'],
            'planned_date' => $blank($i['planned_date'] ?? null) ? null : $i['planned_date'],
            'doctor_id' => $blank($i['doctor_id'] ?? null) ? null : $i['doctor_id'],
            'teeth' => array_values(array_filter((array) ($i['teeth'] ?? []), fn ($t) => $t !== '' && $t !== null)),
        ]))->values()->all()]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'doctor_id' => $this->doctorRule(),
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'target_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
        ] + $this->itemRules('items.*.');
    }

    public function messages(): array
    {
        return parent::messages() + [
            'title.required' => __('Give the plan a short title, for example "Upper right restoration".'),
            'items.required' => __('Add at least one procedure to the plan.'),
            'items.min' => __('Add at least one procedure to the plan.'),
            'target_date.after_or_equal' => __('The target date cannot be before the start date.'),
        ];
    }
}
