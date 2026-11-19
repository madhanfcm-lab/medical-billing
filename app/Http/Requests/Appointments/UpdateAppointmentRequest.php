<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Support\Arr;

class UpdateAppointmentRequest extends StoreAppointmentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('appointment'));
    }

    /** The person on an appointment does not change; book a new one for someone else. */
    protected function wantsNewPatient(): bool
    {
        return false;
    }

    public function rules(): array
    {
        return Arr::except(parent::rules(), ['patient_id', 'new_patient', 'new_patient.name', 'new_patient.gender', 'new_patient.phone']);
    }

    public function after(): array
    {
        return [function ($v) {
            $current = $this->route('appointment');
            $moved = (string) $this->input('appointment_date') !== $current->appointment_date->toDateString()
                || substr((string) $this->input('appointment_time'), 0, 5) !== substr((string) $current->appointment_time, 0, 5);

            $this->checkSlot($v, (int) $this->input('duration_minutes'), $moved);
        }];
    }
}
