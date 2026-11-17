<?php

namespace App\Http\Requests\Payroll;

use App\Enums\PayrollComponentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('payroll.manage');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::enum(PayrollComponentKind::class)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('Say what the adjustment is for.'),
            'amount.required' => __('Enter the amount.'),
            'amount.min' => __('Amount must be at least ₹0.01.'),
            'amount.decimal' => __('Amount can have at most 2 decimal places.'),
        ];
    }
}
