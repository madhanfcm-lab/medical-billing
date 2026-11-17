<?php

namespace App\Http\Resources\Api;

use App\Models\Patient;
use Illuminate\Http\Request;

/** @mixin Patient */
class PatientResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uhid' => $this->uhid,
            'name' => $this->name,
            'gender' => self::enum($this->gender),
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'age' => $this->age_label,
            'phone' => $this->phone,
            'alternate_phone' => $this->alternate_phone,
            'email' => $this->email,
            'address' => $this->address,
            'blood_group' => self::enum($this->blood_group),
            'allergies' => $this->allergies,
            'emergency_contact' => ['name' => $this->emergency_contact_name, 'phone' => $this->emergency_contact_phone],
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'name' => $this->branch->name]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
