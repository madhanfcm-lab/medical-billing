<?php

namespace App\Http\Requests\Dental;

use App\Enums\DentalStatus;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends DentalRequest
{
    protected function prepareForValidation(): void
    {
        $this->blankToNull(['completed_on', 'visit_id']);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(DentalStatus::class)],
            'completed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'visit_id' => $this->visitRule(),
        ];
    }

    public function messages(): array
    {
        return ['completed_on.before_or_equal' => __('The completion date cannot be in the future.'), 'status.required' => 'Choose a status.'];
    }
}
