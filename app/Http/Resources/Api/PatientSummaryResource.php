<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;

/** The few fields other records show about their patient. @mixin \App\Models\Patient */
class PatientSummaryResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'uhid' => $this->uhid, 'name' => $this->name, 'phone' => $this->phone];
    }
}
