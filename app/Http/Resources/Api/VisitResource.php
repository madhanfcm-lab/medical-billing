<?php

namespace App\Http\Resources\Api;

use App\Models\Visit;
use Illuminate\Http\Request;

/** @mixin Visit */
class VisitResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'visit_date' => $this->visit_date->toDateString(),
            'patient' => new PatientSummaryResource($this->whenLoaded('patient')),
            'doctor' => new DoctorResource($this->whenLoaded('doctor')),
            'chief_complaint' => $this->chief_complaint,
            'diagnosis' => $this->diagnosis,
            'treatment_given' => $this->treatment_given,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
