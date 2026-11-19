<?php

namespace App\Http\Requests\Appointments;

use App\Enums\AppointmentType;
use App\Enums\Gender;
use App\Http\Requests\Patients\PatientRequest;
use App\Models\Patient;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    use ChecksAppointmentSlot;

    public const DURATIONS = [10, 15, 20, 30, 45, 60, 90];

    public function authorize(): bool
    {
        return $this->user()->can('appointments.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'allow_overlap' => $this->boolean('allow_overlap'),
            'duration_minutes' => $this->input('duration_minutes') ?: 15,
        ]);

        if ($this->wantsNewPatient() && filled($this->input('new_patient.phone'))) {
            $this->merge(['new_patient' => array_merge($this->input('new_patient'), ['phone' => PatientRequest::cleanPhone((string) $this->input('new_patient.phone'))])]);
        }
    }

    /** A walk-in who is not registered yet: no patient chosen, but their details were typed (and this person may register patients). */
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
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'appointment_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['required', 'integer', Rule::in(self::DURATIONS)],
            'appointment_type' => ['nullable', Rule::enum(AppointmentType::class)],
            'reason' => ['nullable', 'string', 'max:255'],
            'allow_overlap' => ['boolean'],
            'enquiry_id' => ['nullable', 'integer', org_exists('enquiries')],
            'follow_up_id' => ['nullable', 'integer', branch_exists('follow_ups')],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $this->checkSlot($v, (int) $this->input('duration_minutes'));

            if ($v->errors()->isNotEmpty()) {
                return;
            }

            // A follow-up always belongs to one patient; an enquiry already linked to a patient must be that same patient.
            $patientId = $this->wantsNewPatient() ? null : (int) $this->input('patient_id');
            if ($this->filled('follow_up_id') && \App\Models\FollowUp::query()->whereKey($this->input('follow_up_id'))->where('patient_id', '!=', $patientId ?? 0)->exists()) {
                $v->errors()->add('follow_up_id', __('This follow-up belongs to a different patient.'));
            }
            if ($this->filled('enquiry_id') && \App\Models\Enquiry::query()->whereKey($this->input('enquiry_id'))->whereNotNull('patient_id')->where('patient_id', '!=', $patientId ?? 0)->exists()) {
                $v->errors()->add('enquiry_id', __('This enquiry belongs to a different patient.'));
            }
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if ($this->wantsNewPatient()) {
                // the same person registered twice: same mobile number AND same name in this branch
                $twin = Patient::query()->where('phone', $this->input('new_patient.phone'))
                    ->whereRaw('lower(trim(name)) = ?', [mb_strtolower(trim((string) $this->input('new_patient.name')))])->first(['id', 'uhid']);
                if ($twin) {
                    $v->errors()->add('new_patient.phone', "{$this->input('new_patient.name')} is already registered with this mobile number ({$twin->uhid}). Search for that patient instead.");
                }

                return;
            }

            if (! Patient::query()->visibleTo($this->user())->whereKey($this->input('patient_id'))->exists()) {
                $v->errors()->add('patient_id', __('You cannot book for this patient.'));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'patient_id.required' => __('Please select a patient.'),
            'doctor_id.required' => __('Please select a doctor.'),
            'doctor_id.exists' => __('The selected doctor is not available.'),
            'appointment_date.required' => __('Please choose the appointment date.'),
            'appointment_date.after_or_equal' => __('The appointment must be today or a later date.'),
            'appointment_time.required' => __('Please choose the time.'),
            'appointment_time.date_format' => __('Enter the time as HH:MM.'),
            'new_patient.name.required' => __('Enter the new patient\'s name.'),
            'new_patient.gender.required' => __('Select the new patient\'s gender.'),
            'new_patient.phone.required' => __('Enter the new patient\'s mobile number.'),
            'new_patient.phone.regex' => __('Enter a valid 10-digit mobile number.'),
        ];
    }

    /** The fields that belong on the appointment (not the "book anyway" tick, and not the patient being registered). */
    public function details(): array
    {
        return collect($this->validated())->except(['allow_overlap', 'enquiry_id', 'follow_up_id', 'new_patient'])->all();
    }

    /** Name, gender and mobile of the patient to register along with the booking, if any. */
    public function newPatient(): ?array
    {
        return $this->wantsNewPatient() ? $this->validated('new_patient') : null;
    }
}
