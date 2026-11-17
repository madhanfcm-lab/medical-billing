<?php

namespace App\Http\Resources\Api;

use App\Models\Payment;
use Illuminate\Http\Request;

/** @mixin Payment */
class PaymentResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_number' => $this->receipt_number,
            'type' => self::enum($this->type),
            'payment_date' => $this->payment_date->toDateString(),
            'amount' => $this->amount,
            'mode' => self::enum($this->mode),
            'reference_no' => $this->reference_no,
            'balance_after' => $this->balance_after,
            'notes' => $this->notes,
            'patient' => new PatientSummaryResource($this->whenLoaded('patient')),
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? ['id' => $this->invoice->id, 'invoice_number' => $this->invoice->invoice_number] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
