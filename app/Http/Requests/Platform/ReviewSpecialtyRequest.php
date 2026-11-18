<?php

namespace App\Http\Requests\Platform;

use App\Enums\Specialty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewSpecialtyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('platform');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['disable_dental' => $this->boolean('disable_dental')]);
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['keep_dental', 'disable_dental', 'other'])],
            'specialty' => ['required_if:action,other', 'nullable', Rule::enum(Specialty::class)],
            'disable_dental' => ['boolean'],
        ];
    }
}
