<?php

namespace App\Http\Requests\Dental;

class BillItemsRequest extends DentalRequest
{
    protected string $ability = 'bill';

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['integer', branch_exists('dental_plan_items')->where('patient_id', $this->patient()->id)],
            'invoice_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Tick at least one procedure to bill.',
            'items.min' => 'Tick at least one procedure to bill.',
            'items.*.exists' => 'One of the procedures was not found for this patient.',
            'invoice_date.before_or_equal' => 'The bill date cannot be in the future.',
        ];
    }
}
