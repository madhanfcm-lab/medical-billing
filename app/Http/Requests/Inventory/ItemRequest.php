<?php

namespace App\Http\Requests\Inventory;

use App\Models\InventoryItem;
use App\Support\InventoryQty;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => strtoupper(trim((string) $this->input('sku'))),
            'unit' => trim((string) $this->input('unit')),
            'is_active' => $this->boolean('is_active'),
            'track_batches' => $this->boolean('track_batches'),
            'track_expiry' => $this->boolean('track_expiry'),
            'min_stock' => $this->filled('min_stock') ? $this->input('min_stock') : 0,
            'cost_price' => $this->filled('cost_price') ? $this->input('cost_price') : 0,
        ]);
    }

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9._\-\/]*$/', org_unique('inventory_items', 'sku')->ignore($this->route('item'))],
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', org_exists('inventory_categories')->whereNull('deleted_at')],
            'unit' => ['required', 'string', 'max:20'],
            'min_stock' => ['required', 'numeric', 'min:0', 'max:'.InventoryQty::MAX_LINE, 'decimal:0,3'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:'.InventoryQty::MAX_COST, 'decimal:0,2'],
            'track_batches' => ['boolean'],
            'track_expiry' => ['boolean'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }

    /** Once an item has stock history, how it is split into lots cannot change (the lots and the ledger would disagree). */
    public function after(): array
    {
        return [function (Validator $v) {
            $item = $this->route('item');
            if ($item instanceof InventoryItem && $item->hasMovements()
                && ($this->boolean('track_batches') !== $item->track_batches || $this->boolean('track_expiry') !== $item->track_expiry)) {
                $v->errors()->add('track_batches', __('This item already has stock history, so batch and expiry tracking can no longer be changed.'));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'sku.required' => __('Please enter an item code (SKU).'), 'sku.unique' => __('This item code is already used.'),
            'sku.regex' => __('The item code may use letters, numbers and . _ - / only.'),
            'name.required' => __('Please enter the item name.'), 'unit.required' => __('Please enter the unit (e.g. pcs, box, ml).'),
            'min_stock.decimal' => __('The minimum level can have at most 3 decimal places.'),
            'cost_price.decimal' => __('The cost can have at most 2 decimal places.'),
        ];
    }
}
