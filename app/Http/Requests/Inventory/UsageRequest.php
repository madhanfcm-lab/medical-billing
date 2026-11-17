<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class UsageRequest extends FormRequest
{
    use InventoryLineRules;

    public function authorize(): bool
    {
        return $this->user()->can('inventory.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->dropEmptyLines();
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
        ] + $this->lineRules();
    }

    public function messages(): array
    {
        return ['date.before_or_equal' => 'The date cannot be in the future.'] + $this->lineMessages();
    }
}
