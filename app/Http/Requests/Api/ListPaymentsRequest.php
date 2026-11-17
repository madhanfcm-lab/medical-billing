<?php

namespace App\Http\Requests\Api;

use App\Enums\PaymentMode;
use App\Enums\PaymentType;
use Illuminate\Validation\Rule;

class ListPaymentsRequest extends ApiListRequest
{
    /** People who collect money, and doctors (invoices.view) for the payments of their own patients, like PaymentPolicy::view. */
    public function authorize(): bool
    {
        return $this->user()->can('payments.collect') || $this->user()->can('invoices.view');
    }

    protected function permission(): string
    {
        return 'payments.collect';
    }

    protected function filterRules(): array
    {
        return [
            'patient_id' => ['nullable', 'integer'],
            'invoice_id' => ['nullable', 'integer'],
            'mode' => ['nullable', Rule::enum(PaymentMode::class)],
            'type' => ['nullable', Rule::enum(PaymentType::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
