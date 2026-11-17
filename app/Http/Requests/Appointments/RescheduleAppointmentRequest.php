<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Foundation\Http\FormRequest;

/** Dragging an appointment to another slot on the calendar (or changing its doctor). Same rules as editing it. */
class RescheduleAppointmentRequest extends FormRequest
{
    use ChecksAppointmentSlot;

    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('appointment'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['allow_overlap' => $this->boolean('allow_overlap')]);
    }

    public function rules(): array
    {
        return [
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'appointment_time' => ['required', 'date_format:H:i'],
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')->where('is_active', true)->whereNull('deleted_at')],
            'allow_overlap' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [fn ($v) => $this->checkSlot($v, (int) $this->route('appointment')->duration_minutes)];
    }

    public function messages(): array
    {
        return [
            'appointment_date.after_or_equal' => __('An appointment can not be moved to a day that has passed.'),
            'appointment_time.required' => __('Choose the new time.'),
        ];
    }

    /** @return array{appointment_date: string, appointment_time: string, doctor_id: int|null} */
    public function slot(): array
    {
        return ['appointment_date' => $this->validated('appointment_date'), 'appointment_time' => $this->validated('appointment_time'), 'doctor_id' => $this->validated('doctor_id')];
    }
}
