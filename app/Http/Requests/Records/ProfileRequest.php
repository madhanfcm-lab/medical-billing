<?php

namespace App\Http\Requests\Records;

class ProfileRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageRecords', $this->patient());
    }

    public function after(): array
    {
        return [function ($v) {
            if ($this->boolean('allergy_none_known') && filled(trim((string) $this->input('allergies')))) {
                $v->errors()->add('allergy_none_known', __('Either list the allergies or confirm there are none, not both.'));
            }
        }];
    }

    public function rules(): array
    {
        return [
            'allergies' => ['nullable', 'string', 'max:1000'],
            'allergy_none_known' => ['nullable', 'boolean'],
            'allergies_reviewed' => ['nullable', 'boolean'],
            'medical_history' => ['nullable', 'string', 'max:4000'],
            'surgical_history' => ['nullable', 'string', 'max:4000'],
            'family_history' => ['nullable', 'string', 'max:4000'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
