<?php

namespace App\Http\Requests\Appointments;

/** The shading for one doctor: working hours, breaks and leave. */
class CalendarAvailabilityRequest extends CalendarEventsRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), ['doctor_id' => ['required', 'integer', org_exists('doctors')]]);
    }
}
