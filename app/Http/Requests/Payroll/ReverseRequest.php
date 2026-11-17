<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

/** Reasoned reversal of payroll. Whether the person may reverse this particular state is checked by the controller. */
class ReverseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('payroll.manage') || $this->user()->can('payroll.approve');
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function messages(): array
    {
        return ['reason.required' => __('Give a reason: it is kept in the audit trail.'), 'reason.min' => 'Give a short reason (at least 5 characters).'];
    }
}
