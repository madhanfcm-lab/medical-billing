<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.adjust');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['allow_negative' => $this->boolean('allow_negative'), 'pharmacy_enabled' => $this->boolean('pharmacy_enabled')]);
    }

    public function rules(): array
    {
        return ['allow_negative' => ['boolean'], 'pharmacy_enabled' => ['boolean'], 'expiry_days' => ['required', 'integer', 'min:1', 'max:365']];
    }

    public function messages(): array
    {
        return ['expiry_days.required' => __('Enter how many days ahead to warn about expiry.'), 'expiry_days.max' => 'Choose between 1 and 365 days.'];
    }
}
