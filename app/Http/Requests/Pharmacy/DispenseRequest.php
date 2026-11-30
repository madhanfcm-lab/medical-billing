<?php

namespace App\Http\Requests\Pharmacy;

use Illuminate\Foundation\Http\FormRequest;

/** Confirming a dispensing: how many units of each prescribed medicine are handed over now. The service re-checks everything against the database. */
class DispenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pharmacy.dispense');
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:64'],
            'lines' => ['required', 'array', 'max:60'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['lines.*.quantity.integer' => __('Enter a whole number of units.'), 'lines.*.quantity.min' => __('A quantity cannot be negative.')];
    }
}
