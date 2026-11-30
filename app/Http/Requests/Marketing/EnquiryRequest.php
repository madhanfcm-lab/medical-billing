<?php

namespace App\Http\Requests\Marketing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One request class for every public form; the form is named by the route's "form" default (contact, demo, quote, product). */
class EnquiryRequest extends FormRequest
{
    public const CLINIC_TYPES = ['General practice', 'Dental', 'Eye care', 'Dermatology', 'Physiotherapy', 'Paediatrics', 'Gynaecology', 'ENT', 'Orthopaedics', 'Multi-specialty clinic', 'Other'];

    public function authorize(): bool
    {
        return true;
    }

    public function form(): string
    {
        return (string) $this->route()?->defaults['form'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $common = [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-.\s]{6,30}$/'],
            'organization' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:3000'],
            'website_url' => ['nullable', 'string', 'max:200'],   // honeypot: hidden from people, filled in by robots
        ];

        return match ($this->form()) {
            'contact' => array_merge($common, [
                'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-.\s]{6,30}$/'],
                'subject' => ['required', 'string', 'max:190'],
                'message' => ['required', 'string', 'min:5', 'max:3000'],
                'topic' => ['nullable', 'in:general,sales'],
            ]),
            'demo' => array_merge($common, [
                'organization' => ['required', 'string', 'max:150'],
                'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-.\s]{6,30}$/'],
                'product' => ['nullable', 'string', 'max:120'],
                'clinic_type' => ['required', 'string', Rule::in(self::CLINIC_TYPES)],
                'doctors' => ['required', 'integer', 'min:1', 'max:500'],
                'branches' => ['required', 'integer', 'min:1', 'max:500'],
            ]),
            'quote' => array_merge($common, [
                'organization' => ['required', 'string', 'max:150'],
                'plan' => ['nullable', 'string', 'max:100'],
                'branches' => ['nullable', 'integer', 'min:1', 'max:500'],
            ]),
            default => array_merge($common, [
                'branches' => ['nullable', 'integer', 'min:1', 'max:500'],
                'message' => ['required', 'string', 'min:5', 'max:3000'],
            ]),
        };
    }

    public function attributes(): array
    {
        return ['branches' => 'number of branches', 'organization' => 'clinic name', 'name' => 'contact person', 'clinic_type' => 'clinic type', 'doctors' => 'number of doctors'];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter a phone number using digits, spaces, + and - only.'];
    }

    public function isRobot(): bool
    {
        return filled($this->input('website_url'));
    }
}
