<?php

namespace App\Http\Requests\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** What the calendar asks for as the person moves around it: a date window and the filters. */
class CalendarEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('appointments.view');
    }

    public function rules(): array
    {
        return [
            // FullCalendar sends ISO strings, with or without a time and offset; only the day matters
            'start' => ['required', 'string', 'max:40', 'regex:/^\d{4}-\d{2}-\d{2}/'],
            'end' => ['required', 'string', 'max:40', 'regex:/^\d{4}-\d{2}-\d{2}/'],
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')],
            // a branch the person may actually work in (in a single-branch session the branch is fixed and this is ignored)
            'branch_id' => ['nullable', 'integer', Rule::in($this->user()->accessibleBranches()->pluck('id')->all())],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'type' => ['nullable', Rule::enum(AppointmentType::class)],
        ];
    }

    public function fromDate(): string
    {
        return substr((string) $this->input('start'), 0, 10);
    }

    public function toDate(): string
    {
        // FullCalendar's end is exclusive: the day after the last visible day
        return Carbon::parse(substr((string) $this->input('end'), 0, 10))->subDay()->toDateString();
    }
}
