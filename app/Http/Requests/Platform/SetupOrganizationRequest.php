<?php

namespace App\Http\Requests\Platform;

use App\Enums\Specialty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** "Set up this clinic": the new-clinic form (name, specialty, branch details, first clinic admin) applied to the placeholder. */
class SetupOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('platform');
    }

    public function rules(): array
    {
        return [
            'clinic_name' => ['required', 'string', 'max:150'],
            'specialty' => ['required', Rule::enum(Specialty::class)],
            'branch_name' => ['required', 'string', 'max:120'],
            'branch_address' => ['nullable', 'string', 'max:500'],
            'branch_phone' => ['nullable', 'string', 'max:20'],
            'branch_email' => ['nullable', 'email:rfc', 'max:150'],
            'admin_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'lowercase', 'unique:users,email'],
            'phone' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['nullable', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'clinic_name.required' => __('Please enter the clinic or hospital name.'),
            'specialty.required' => __('Choose the clinic\'s main specialty.'),
            'branch_name.required' => __('Please name the first branch.'),
            'admin_name.required' => __('Please enter the name of the person who will manage the clinic.'),
            'email.unique' => __('This e-mail already has a login. Use another one.'),
            'phone.regex' => __('Enter a valid 10-digit mobile number.'),
        ];
    }
}
