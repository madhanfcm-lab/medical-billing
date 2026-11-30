<?php

namespace App\Http\Requests\Patients;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PatientRequest extends FormRequest
{
    private const MOBILE = '/^[6-9]\d{9}$/';

    public function authorize(): bool
    {
        return $this->user()->can('patients.manage');
    }

    /** Tolerate "+91 98765 43210" / "098765-43210" pasted by reception: only the 10 digits are kept. */
    public static function cleanPhone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    protected function prepareForValidation(): void
    {
        foreach (['phone', 'alternate_phone', 'emergency_contact_phone'] as $key) {
            if ($this->filled($key)) {
                $this->merge([$key => self::cleanPhone($this->input($key))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'phone' => ['required', 'regex:'.self::MOBILE],
            'alternate_phone' => ['nullable', 'regex:'.self::MOBILE],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'state_code' => ['nullable', Rule::in(array_keys(config('gst_states')))],
            'blood_group' => ['nullable', Rule::enum(BloodGroup::class)],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'regex:'.self::MOBILE],
        ];
    }

    /**
     * Families share a mobile number, so the number alone is not a duplicate. The same number AND the same name
     * in this branch almost certainly is the same person registered twice.
     */
    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $twin = Patient::query()->where('phone', $this->input('phone'))
                ->whereRaw('lower(trim(name)) = ?', [mb_strtolower(trim((string) $this->input('name')))])
                ->when($this->route('patient'), fn ($q, $self) => $q->whereKeyNot($self->id))
                ->first(['id', 'uhid']);

            if ($twin) {
                $v->errors()->add('phone', "{$this->input('name')} is already registered with this mobile number ({$twin->uhid}). Open that patient instead, or use a different name for a family member.");

                return;
            }

            // The same name and date of birth under another number is probably the same person who changed phone: ask before registering again.
            if (filled($this->input('date_of_birth')) && ! $this->boolean('confirm_duplicate')) {
                $same = Patient::query()->whereDate('date_of_birth', $this->input('date_of_birth'))
                    ->whereRaw('lower(trim(name)) = ?', [mb_strtolower(trim((string) $this->input('name')))])
                    ->when($this->route('patient'), fn ($q, $self) => $q->whereKeyNot($self->id))
                    ->first(['id', 'uhid']);
                if ($same) {
                    $v->errors()->add('confirm_duplicate', "A patient with this name and date of birth is already registered ({$same->uhid}). Open that patient, or tick the box to register this as a different person.");
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('Please enter the patient\'s name.'),
            'gender.required' => __('Please select a gender.'),
            'date_of_birth.before_or_equal' => __('Date of birth cannot be in the future.'),
            'date_of_birth.after' => __('Please enter a valid date of birth.'),
            'phone.required' => __('Mobile number is required.'),
            'phone.regex' => __('Enter a valid 10-digit Indian mobile number (starts with 6-9).'),
            'alternate_phone.regex' => __('Enter a valid 10-digit Indian mobile number.'),
            'emergency_contact_phone.regex' => __('Enter a valid 10-digit Indian mobile number.'),
            'email.email' => __('Enter a valid e-mail address.'),
        ];
    }
}
