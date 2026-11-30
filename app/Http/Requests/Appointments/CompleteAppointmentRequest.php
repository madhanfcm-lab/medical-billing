<?php

namespace App\Http\Requests\Appointments;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;

/** Completing an arrived appointment with no finalized consultation: who may (AppointmentPolicy::complete) and the reason that is audited. */
class CompleteAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $appointment = $this->route('appointment');

        return $appointment instanceof Appointment && $this->user()->can('complete', $appointment);
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function messages(): array
    {
        return ['reason.required' => __('Say why this visit is being closed without a consultation.'), 'reason.min' => __('Please give a short reason (at least 5 characters).')];
    }
}
