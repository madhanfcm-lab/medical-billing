<?php

namespace App\Http\Requests\Platform;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('platform');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'subdomain' => ['nullable', 'regex:/^[a-z0-9]([a-z0-9-]{0,38}[a-z0-9])?$/', 'not_in:'.implode(',', Organization::RESERVED_SUBDOMAINS), Rule::unique('organizations', 'subdomain')->ignore($this->route('organization'))],
            'max_branches' => ['required', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['boolean'],
            'trial_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'paid_until' => ['nullable', 'date_format:Y-m-d'],
            'price_per_branch' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
