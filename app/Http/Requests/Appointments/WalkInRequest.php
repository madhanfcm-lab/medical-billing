<?php

namespace App\Http\Requests\Appointments;

use App\Enums\AppointmentType;
use App\Enums\Gender;
use App\Http\Requests\Patients\PatientRequest;
use App\Models\Patient;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A patient who walks in with no booking: an existing patient, or a new one registered in the same step. */
class WalkInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('appointments.manage');
    }

    protected function prepareForValidation(): void
    {
        if ($this->wantsNewPatient() && filled($this->input('new_patient.phone'))) {
            $this->merge(['new_patient' => array_merge($this->input('new_patient'), ['phone' => PatientRequest::cleanPhone((string) $this->input('new_patient.phone'))])]);
        }
    }

    protected function wantsNewPatient(): bool
    {
        return $this->user()->can('patients.manage') && ! $this->filled('patient_id') && is_array($this->input('new_patient'));
    }

    public function rules(): array
    {
        $new = $this->wantsNewPatient();

        return [
            'patient_id' => $new ? ['nullable'] : ['required', 'integer', branch_exists('patients')->whereNull('deleted_at')],
            'new_patient' => ['nullable', 'array'],
            'new_patient.name' => $new ? ['required', 'string', 'max:150'] : ['prohibited'],
            'new_patient.gender' => $new ? ['required', Rule::enum(Gender::class)] : ['prohibited'],
            'new_patient.phone' => $new ? ['required', 'regex:/^[6-9]\d{9}$/'] : ['prohibited'],
            'doctor_id' => ['required', 'integer', org_exists('doctors')->where('is_active', true)->whereNull('deleted_at')],
            'appointment_type' => ['nullable', Rule::enum(AppointmentType::class)],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if ($this->wantsNewPatient()) {
                $twin = Patient::query()->where('phone', $this->input('new_patient.phone'))
                    ->whereRaw('lower(trim(name)) = ?', [mb_strtolower(trim((string) $this->input('new_patient.name')))])->first(['id', 'uhid']);
                if ($twin) {
                    $v->errors()->add('new_patient.phone', "{$this->input('new_patient.name')} is already registered with this mobile number ({$twin->uhid}). Search for that patient instead.");
                }

                return;
            }
            if (! Patient::query()->visibleTo($this->user())->whereKey($this->input('patient_id'))->exists()) {
                $v->errors()->add('patient_id', __('You cannot register a walk-in for this patient.'));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'patient_id.required' => __('Please select a patient, or enter the new patient\'s details.'),
            'doctor_id.required' => __('Please select a doctor.'),
            'new_patient.name.required' => __('Enter the new patient\'s name.'),
            'new_patient.gender.required' => __('Select the new patient\'s gender.'),
            'new_patient.phone.required' => __('Enter the new patient\'s mobile number.'),
            'new_patient.phone.regex' => __('Enter a valid 10-digit mobile number.'),
        ];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return collect($this->validated())->except(['new_patient'])->all();
    }

    /** @return array<string, mixed>|null */
    public function newPatient(): ?array
    {
        return $this->wantsNewPatient() ? $this->validated('new_patient') : null;
    }
}
