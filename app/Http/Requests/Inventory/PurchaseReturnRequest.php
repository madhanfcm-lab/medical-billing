<?php

namespace App\Http\Requests\Inventory;

use App\Support\InventoryQty;
use Illuminate\Foundation\Http\FormRequest;

/** Goods returned to a supplier. The form lists every line of the purchase; only the lines with a quantity are returned. */
class PurchaseReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.manage');   // the branch check is the policy's, in the controller
    }

    protected function prepareForValidation(): void
    {
        $lines = collect((array) $this->input('lines'))
            ->filter(fn ($l) => is_array($l) && filled($l['quantity'] ?? null) && (float) $l['quantity'] != 0.0)->values()->all();
        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'return_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'credit_note_no' => ['nullable', 'string', 'max:60'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.purchase_item_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:'.InventoryQty::MAX_LINE, 'decimal:0,3'],
        ];
    }

    public function messages(): array
    {
        return [
            'return_date.before_or_equal' => 'The date cannot be in the future.',
            'reason.required' => 'Please say why the goods are going back.',
            'lines.required' => 'Enter a quantity on at least one line.',
            'lines.min' => 'Enter a quantity on at least one line.',
            'lines.*.quantity.gt' => 'Quantities must be more than zero.',
            'lines.*.quantity.decimal' => 'A quantity can have at most 3 decimal places.',
        ];
    }
}
