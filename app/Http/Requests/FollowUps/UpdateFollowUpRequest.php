<?php

namespace App\Http\Requests\FollowUps;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('followUp'));
    }

    protected function prepareForValidation(): void
    {
        $merge = ['follow_up_time' => $this->filled('follow_up_time') ? $this->input('follow_up_time') : null];
        if ($this->user()->hasRole('doctor')) {
            $merge['doctor_id'] = $this->user()->doctorProfile?->id;
        }
        $this->merge($merge);
    }

    public function rules(): array
    {
        $current = $this->route('followUp')->follow_up_date->toDateString();

        return [
            'doctor_id' => ['required', 'integer', org_exists('doctors')->where('is_active', true)->whereNull('deleted_at')],
            // a date that is already set may stay as it is; a new one must be today or later
            'follow_up_date' => ['required', 'date_format:Y-m-d', $this->input('follow_up_date') === $current ? 'date' : 'after_or_equal:today'],
            'follow_up_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['doctor_id.required' => __('Please select a doctor.'), 'follow_up_date.after_or_equal' => __('Follow-up date must be today or later.'), 'reason.required' => 'Please say what the follow-up is for.'];
    }
}
