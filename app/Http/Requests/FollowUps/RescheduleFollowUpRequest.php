<?php

namespace App\Http\Requests\FollowUps;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('followUp'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['follow_up_time' => $this->filled('follow_up_time') ? $this->input('follow_up_time') : null]);
    }

    public function rules(): array
    {
        return [
            'follow_up_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'follow_up_time' => ['nullable', 'date_format:H:i'],
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')->where('is_active', true)->whereNull('deleted_at')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'follow_up_date.required' => __('Please choose the new date.'),
            'follow_up_date.after_or_equal' => __('The new date must be today or later.'),
            'follow_up_time.date_format' => __('Enter the time as HH:MM.'),
        ];
    }
}
