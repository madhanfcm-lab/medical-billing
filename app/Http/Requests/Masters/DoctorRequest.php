<?php

namespace App\Http\Requests\Masters;

use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('masters.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'show_on_website' => $this->boolean('show_on_website'),
            'remove_photo' => $this->boolean('remove_photo'),
            'consultation_fee' => $this->input('consultation_fee') === null || $this->input('consultation_fee') === '' ? 0 : $this->input('consultation_fee'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'specialization' => ['nullable', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer', org_exists('departments')->whereNull('deleted_at')],
            'user_id' => ['nullable', 'integer', org_exists('users'), Rule::unique(Doctor::class)->ignore($this->route('doctor'))],
            'phone' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'consultation_fee' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'is_active' => ['boolean'],
            'qualifications' => ['nullable', 'string', 'max:200'],
            'bio' => ['nullable', 'string', 'max:1500'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:70'],
            'languages' => ['nullable', 'string', 'max:120'],
            'photo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:6144'],
            'remove_photo' => ['boolean'],
            'show_on_website' => ['boolean'],
            'website_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('Please enter the doctor\'s name.'),
            'phone.regex' => __('Enter a valid 10-digit Indian mobile number.'),
            'photo.image' => __('The photo must be an image (PNG, JPG or WebP).'),
            'photo.max' => __('The photo may not be larger than 6 MB.'),
            'consultation_fee.decimal' => __('Fee can have at most 2 decimal places.'),
            'consultation_fee.min' => __('Fee cannot be negative.'),
            'user_id.unique' => __('This login is already linked to another doctor.'),
        ];
    }
}
