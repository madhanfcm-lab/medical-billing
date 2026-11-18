<?php

namespace App\Http\Requests\Marketing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DemoRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'clinic_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-.\s]{6,30}$/'],
            'specialty' => ['nullable', Rule::in(array_keys((array) config('specialties.registry')))],
            'branches' => ['nullable', 'integer', 'min:1', 'max:500'],
            'message' => ['nullable', 'string', 'max:2000'],
            'company_website' => ['nullable', 'string', 'max:200'],   // honeypot: hidden from people, filled in by robots
        ];
    }

    public function attributes(): array
    {
        return ['clinic_name' => 'clinic name', 'branches' => 'number of branches'];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter a phone number using digits, spaces, + and - only.'];
    }

    public function isRobot(): bool
    {
        return filled($this->input('company_website'));
    }
}
