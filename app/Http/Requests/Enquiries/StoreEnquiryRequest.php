<?php

namespace App\Http\Requests\Enquiries;

use App\Models\Enquiry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An enquiry typed in by the front desk (a phone call, a walk-in, a WhatsApp message). */
class StoreEnquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('enquiries.manage');
    }

    protected function prepareForValidation(): void
    {
        $digits = preg_replace('/\D+/', '', (string) $this->input('phone'));
        $this->merge(['phone' => strlen($digits) === 12 && str_starts_with($digits, '91') ? substr($digits, 2) : $digits]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'branch_id' => ['nullable', 'integer', org_exists('branches')->where('is_active', true)],
            'treatment' => ['nullable', 'string', 'max:150'],
            'preferred_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time_slot' => ['nullable', 'string', 'max:60'],
            'message' => ['nullable', 'string', 'max:1000'],
            'source' => ['required', Rule::in(array_diff(array_keys(Enquiry::SOURCES), ['website']))],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('Please enter the person\'s name.'),
            'phone.regex' => __('Enter a valid 10-digit mobile number.'),
            'preferred_date.after_or_equal' => __('The preferred date cannot be in the past.'),
            'source.in' => __('Choose how the enquiry came in.'),
        ];
    }
}
