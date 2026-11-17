<?php

namespace App\Http\Requests\Records;

class MedicationRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageRecords', $this->patient());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_current' => $this->boolean('is_current')]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'dosage' => ['nullable', 'string', 'max:100'],
            'frequency' => ['nullable', 'string', 'max:100'],
            'started_on' => ['nullable', 'date_format:Y-m-d'],
            'stopped_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:started_on'],
            'is_current' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['name.required' => __('Please enter the medicine.'), 'stopped_on.after_or_equal' => 'The stop date cannot be before the start date.'];
    }
}
