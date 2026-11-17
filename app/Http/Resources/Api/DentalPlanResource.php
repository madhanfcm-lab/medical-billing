<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;

/** A treatment plan with its procedures. Clinical notes and X-ray / consent files are deliberately not part of the API. @mixin \App\Models\DentalPlan */
class DentalPlanResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'status' => self::enum($this->status),
            'diagnosis' => $this->diagnosis,
            'notes' => $this->notes,
            'start_date' => $this->start_date?->toDateString(),
            'target_date' => $this->target_date?->toDateString(),
            'patient' => new PatientSummaryResource($this->whenLoaded('patient')),
            'doctor' => new DoctorResource($this->whenLoaded('doctor')),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'id' => $i->id,
                'service' => $i->service ? ['id' => $i->service->id, 'name' => $i->service->name] : null,
                'description' => $i->description,
                'teeth' => $i->teeth ?? [],
                'priority' => self::enum($i->priority),
                'status' => self::enum($i->status),
                'estimated_price' => $i->estimated_price,
                'discount_amount' => $i->discount_amount,
                'net_amount' => from_paise($i->netPaise()),
                'planned_date' => $i->planned_date?->toDateString(),
                'completed_on' => $i->completed_on?->toDateString(),
                'billed' => $i->isBilled(),
                'invoice_number' => $i->isBilled() ? $i->invoice?->invoice_number : null,
                'doctor' => $i->doctor ? ['id' => $i->doctor->id, 'name' => $i->doctor->name] : null,
            ])->all()),
            'total_amount' => $this->whenLoaded('items', fn () => from_paise($this->totalPaise())),
            'progress' => $this->whenLoaded('items', fn () => $this->progress()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
