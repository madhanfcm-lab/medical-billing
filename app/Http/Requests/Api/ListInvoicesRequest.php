<?php

namespace App\Http\Requests\Api;

use App\Enums\InvoiceStatus;
use Illuminate\Validation\Rule;

class ListInvoicesRequest extends ApiListRequest
{
    protected function permission(): string
    {
        return 'invoices.view';
    }

    protected function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'patient_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'due_only' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
