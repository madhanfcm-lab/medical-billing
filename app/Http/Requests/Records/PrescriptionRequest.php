<?php

namespace App\Http\Requests\Records;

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
    }

    public function rules(): array
    {
        return [
            'prescribed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'advice' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.drug' => ['nullable', 'string', 'max:150'],
            'items.*.dosage' => ['nullable', 'string', 'max:100'],
            'items.*.frequency' => ['nullable', 'string', 'max:100'],
            'items.*.duration' => ['nullable', 'string', 'max:100'],
            'items.*.instructions' => ['nullable', 'string', 'max:255'],
        ] + $this->doctorAndVisitRules();
    }

    public function messages(): array
    {
        return ['items.required' => __('Add at least one medicine.'), 'items.min' => __('Add at least one medicine.'), 'prescribed_on.before_or_equal' => 'The date cannot be in the future.'];
    }
}
