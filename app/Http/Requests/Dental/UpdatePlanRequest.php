<?php

namespace App\Http\Requests\Dental;

class UpdatePlanRequest extends DentalRequest
{
    protected function prepareForValidation(): void
    {
        $this->blankToNull(['doctor_id', 'start_date', 'target_date', 'diagnosis', 'notes']);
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
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['title.required' => 'Give the plan a short title.'];
    }
}
