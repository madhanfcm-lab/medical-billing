<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;

/** Money is always a string with two decimals ("1250.00"), never a float. @mixin \App\Models\Invoice */
class InvoiceResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'invoice_date' => $this->invoice_date->toDateString(),
            'status' => self::enum($this->status),
            'patient' => new PatientSummaryResource($this->whenLoaded('patient')),
            'doctor' => new DoctorResource($this->whenLoaded('doctor')),
            'visit_id' => $this->visit_id,
            'subtotal' => $this->subtotal,
            'discount_amount' => $this->discount_amount,
            'discount_reason' => $this->discount_reason,
            'tax_amount' => $this->tax_amount,
            'grand_total' => $this->grand_total,
            'paid_amount' => $this->paid_amount,
            'balance_amount' => $this->balance_amount,
            'notes' => $this->notes,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'id' => $i->id,
                'description' => $i->description,
                'quantity' => (int) $i->quantity,
                'unit_price' => $i->unit_price,
                'discount_amount' => $i->discount_amount,
                'gst_percent' => $i->gst_percent,
                'tax_amount' => $i->tax_amount,
                'line_total' => $i->line_total,
            ])->all()),
            'payments' => $this->whenLoaded('payments', fn () => PaymentResource::collection($this->payments)->resolve()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
