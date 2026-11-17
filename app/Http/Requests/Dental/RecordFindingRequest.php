<?php

namespace App\Http\Requests\Dental;

use App\Enums\DentalCondition;
use App\Support\DentalNotation;
use Illuminate\Validation\Rule;

class RecordFindingRequest extends DentalRequest
{
    protected function prepareForValidation(): void
    {
        $this->blankToNull(['visit_id', 'doctor_id', 'recorded_on', 'notes']);
    }

    public function rules(): array
    {
        return [
            'tooth' => $this->toothRule(true),
            'condition' => ['required', Rule::enum(DentalCondition::class)],
            'surfaces' => ['nullable', 'array'],
            'surfaces.*' => ['string', Rule::in(array_keys(DentalNotation::SURFACES))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'recorded_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'visit_id' => $this->visitRule(),
            'doctor_id' => $this->doctorRule(),
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['condition.required' => 'Choose what you found on the tooth.'];
    }
}
