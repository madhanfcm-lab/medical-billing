<?php

namespace App\Http\Requests\Dental;

use App\Enums\DentalNoteType;
use Illuminate\Validation\Rule;

class StoreNoteRequest extends DentalRequest
{
    protected function prepareForValidation(): void
    {
        $this->blankToNull(['tooth', 'dental_plan_id', 'dental_plan_item_id', 'visit_id', 'noted_on']);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(DentalNoteType::class)],
            'body' => ['required', 'string', 'max:5000'],
            'tooth' => $this->toothRule(),
            'dental_plan_id' => $this->planRule(),
            'dental_plan_item_id' => $this->itemRule(),
            'visit_id' => $this->visitRule(),
            'noted_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return ['body.required' => __('Write the note.'), 'type.required' => __('Choose the kind of note.'), 'noted_on.before_or_equal' => 'The date cannot be in the future.'];
    }
}
