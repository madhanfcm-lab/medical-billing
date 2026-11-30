<?php

namespace App\Http\Requests\Pharmacy;

use App\Enums\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Billing a dispensing. Taking money at the same time needs the permission to collect payments. */
class BillDispensingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pharmacy.bill');
    }

    public function rules(): array
    {
        $paying = (float) $this->input('pay_amount', 0) > 0;

        return [
            'pay_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'pay_mode' => [Rule::requiredIf($paying), 'nullable', Rule::in(array_keys(PaymentMode::options()))],
            'pay_reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if ((float) $this->input('pay_amount', 0) > 0) {
                if (! $this->user()->can('payments.collect')) {
                    $v->errors()->add('pay_amount', __('You are not allowed to collect payments. Bill without a payment.'));
                } elseif ($this->filled('pay_mode') && PaymentMode::from($this->input('pay_mode'))->requiresReference() && ! $this->filled('pay_reference')) {
                    $v->errors()->add('pay_reference', __('Enter the payment reference.'));
                }
            }
        }];
    }
}
