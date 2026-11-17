<?php

namespace App\Http\Requests\Api;

use App\Enums\AppointmentStatus;
use Illuminate\Validation\Rule;

class ListAppointmentsRequest extends ApiListRequest
{
    protected function permission(): string
    {
        return 'appointments.view';
    }

    protected function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'doctor_id' => ['nullable', 'integer'],
            'patient_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
