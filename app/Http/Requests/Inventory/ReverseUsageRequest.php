<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class ReverseUsageRequest extends FormRequest
{
    /** Reversing is a correction of the stock history, so it needs the same permission as other corrections. */
    public function authorize(): bool
    {
        return $this->user()->can('inventory.adjust');
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:200'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Please say why this usage is being reversed.', 'date.before_or_equal' => 'The date cannot be in the future.'];
    }
}
