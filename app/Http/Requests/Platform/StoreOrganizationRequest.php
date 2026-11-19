<?php

namespace App\Http\Requests\Platform;

use App\Enums\Specialty;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('platform');
    }

    public function rules(): array
    {
        return [
            'clinic_name' => ['required', 'string', 'max:150'],
            'admin_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'lowercase', 'unique:users,email'],
            'phone' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['nullable', Password::defaults()],
            'subdomain' => ['nullable', 'regex:/^[a-z0-9]([a-z0-9-]{0,38}[a-z0-9])?$/', 'not_in:'.implode(',', Organization::RESERVED_SUBDOMAINS), Rule::unique('organizations', 'subdomain')],
            'specialty' => ['nullable', Rule::enum(Specialty::class)],
            'max_branches' => ['required', 'integer', 'min:1', 'max:1000'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }

    public function messages(): array
    {
        return [
            'clinic_name.required' => __('Please enter the clinic or hospital name.'),
            'admin_name.required' => __('Please enter the name of the person who will manage the clinic.'),
            'email.unique' => __('This e-mail already has a login. Use another one.'),
            'phone.regex' => __('Enter a valid 10-digit mobile number.'),
        ];
    }
}
