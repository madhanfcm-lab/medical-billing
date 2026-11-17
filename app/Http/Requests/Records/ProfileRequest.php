<?php

namespace App\Http\Requests\Records;

class ProfileRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageRecords', $this->patient());
    }

    public function rules(): array
    {
        return [
            'allergies' => ['nullable', 'string', 'max:1000'],
            'medical_history' => ['nullable', 'string', 'max:4000'],
            'surgical_history' => ['nullable', 'string', 'max:4000'],
            'family_history' => ['nullable', 'string', 'max:4000'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
