<?php

namespace App\Http\Resources\Api;

use App\Models\Appointment;
use Illuminate\Http\Request;

/** @mixin Appointment */
class AppointmentResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_number' => $this->booking_number,
            'status' => self::enum($this->status),
            'type' => self::enum($this->appointment_type),
            'appointment_date' => $this->appointment_date->toDateString(),
            'appointment_time' => substr((string) $this->appointment_time, 0, 5),
            'time_label' => $this->time_label,
            'duration_minutes' => (int) $this->duration_minutes,
            'reason' => $this->reason,
            'patient' => new PatientSummaryResource($this->whenLoaded('patient')),
            'doctor' => new DoctorResource($this->whenLoaded('doctor')),
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'name' => $this->branch->name]),
            'visit_id' => $this->visit_id,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
