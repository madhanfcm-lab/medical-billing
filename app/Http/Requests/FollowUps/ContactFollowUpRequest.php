<?php

namespace App\Http\Requests\FollowUps;

use App\Enums\ConfirmationMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('followUp'));
    }

    public function rules(): array
    {
        return ['via' => ['required', Rule::enum(ConfirmationMode::class)], 'note' => ['nullable', 'string', 'max:255']];
    }

    public function messages(): array
    {
        return ['via.required' => 'Choose how the patient was contacted.'];
    }
}
