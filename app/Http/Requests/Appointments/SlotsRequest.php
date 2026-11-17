<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Free start times of one doctor on one day (the booking pop-up offers them as buttons). */
class SlotsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('appointments.view');
    }

    public function rules(): array
    {
        return [
            'doctor_id' => ['required', 'integer', org_exists('doctors')->where('is_active', true)->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'duration' => ['nullable', 'integer', Rule::in(StoreAppointmentRequest::DURATIONS)],
            'ignore' => ['nullable', 'integer'],
        ];
    }
}
