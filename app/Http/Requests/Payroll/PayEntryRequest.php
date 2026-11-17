<?php

namespace App\Http\Requests\Payroll;

use App\Enums\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('payroll.pay');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['confirm_existing' => $this->boolean('confirm_existing')]);
    }

    public function rules(): array
    {
        return [
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:2000-01-01'],
            'mode' => ['required', Rule::enum(PaymentMode::class)],
            'reference_no' => [Rule::requiredIf(fn () => PaymentMode::tryFrom((string) $this->input('mode'))?->requiresReference() ?? false), 'nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:200'],
            'confirm_existing' => ['boolean'],
        ];
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated();
        if (! PaymentMode::from($data['mode'])->requiresReference()) {
            $data['reference_no'] = null;
        }

        return $key === null ? $data : data_get($data, $key, $default);
    }

    public function messages(): array
    {
        return [
            'payment_date.required' => __('Enter the payment date.'),
            'payment_date.before_or_equal' => __('Payment date cannot be in the future.'),
            'mode.required' => __('Select a payment mode.'),
            'reference_no.required' => __('Reference number is required for non-cash payments.'),
        ];
    }
}
