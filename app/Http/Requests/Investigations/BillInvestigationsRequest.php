<?php

namespace App\Http\Requests\Investigations;

use App\Enums\PaymentMode;
use App\Http\Requests\Records\RecordsRequest;
use Illuminate\Validation\Rule;

/** Billing chosen tests. Taking money at the same time needs the permission to collect payments. */
class BillInvestigationsRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('billInvestigations', $this->patient());
    }

    public function rules(): array
    {
        $paying = (float) $this->input('pay_amount', 0) > 0;

        return [
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*' => ['integer'],
            'pay_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'pay_mode' => [Rule::requiredIf($paying), 'nullable', Rule::in(array_keys(PaymentMode::options()))],
            'pay_reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty() || (float) $this->input('pay_amount', 0) <= 0) {
                return;
            }
            if (! $this->user()->can('payments.collect')) {
                $v->errors()->add('pay_amount', __('You are not allowed to collect payments. Bill without a payment.'));
            } elseif ($this->filled('pay_mode') && PaymentMode::from($this->input('pay_mode'))->requiresReference() && ! $this->filled('pay_reference')) {
                $v->errors()->add('pay_reference', __('Enter the payment reference.'));
            }
        }];
    }

    public function messages(): array
    {
        return ['items.required' => __('Choose at least one test to bill.')];
    }
}
