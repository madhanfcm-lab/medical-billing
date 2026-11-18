<?php

namespace App\Http\Requests\Platform;

use App\Enums\Specialty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSpecialtiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('platform');
    }

    public function rules(): array
    {
        return [
            'specialties' => ['required', 'array', 'min:1'],
            'specialties.*' => ['required', Rule::enum(Specialty::class)],
            'primary_specialty' => ['required', Rule::enum(Specialty::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'specialties.required' => __('Enable at least one specialty.'),
            'specialties.min' => __('Enable at least one specialty.'),
            'primary_specialty.required' => __('Choose the main specialty.'),
        ];
    }
}
