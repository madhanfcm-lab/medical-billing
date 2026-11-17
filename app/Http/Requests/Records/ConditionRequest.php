<?php

namespace App\Http\Requests\Records;

use App\Enums\ConditionStatus;
use Illuminate\Validation\Rule;

class ConditionRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageRecords', $this->patient());
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'status' => ['required', Rule::enum(ConditionStatus::class)],
            'diagnosed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['name.required' => __('Please enter the condition.'), 'diagnosed_on.before_or_equal' => 'The diagnosis date cannot be in the future.'];
    }
}
