<?php

namespace App\Http\Requests\Platform;

use App\Enums\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('platform');
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'mode' => ['required', Rule::enum(PaymentMode::class)],
            'months' => ['required', 'integer', 'min:1', 'max:36'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => __('Enter the amount received.'),
            'paid_on.before_or_equal' => __('The payment date cannot be in the future.'),
            'months.required' => __('How many months does this payment cover?'),
            'mode.required' => __('Choose how they paid.'),
        ];
    }
}
