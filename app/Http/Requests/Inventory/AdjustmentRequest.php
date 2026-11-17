<?php

namespace App\Http\Requests\Inventory;

use App\Enums\InventoryMovementType;
use App\Support\InventoryQty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('inventory.adjust');
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(InventoryMovementType::class)->only(InventoryMovementType::adjustments())],
            'item_id' => ['required', 'integer', org_exists('inventory_items')->whereNull('deleted_at')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:'.InventoryQty::MAX_LINE, 'decimal:0,3'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:'.InventoryQty::MAX_COST, 'decimal:0,2'],
            'batch_id' => ['nullable', 'integer', branch_exists('inventory_batches')],
            'batch_no' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => __('Choose what kind of adjustment this is.'), 'item_id.required' => __('Choose the item.'),
            'quantity.gt' => __('The quantity must be more than zero.'), 'quantity.decimal' => __('A quantity can have at most 3 decimal places.'),
            'reason.required' => __('A reason is required for every adjustment.'), 'reason.min' => __('Please give a short reason.'),
            'date.before_or_equal' => __('The date cannot be in the future.'),
        ];
    }
}
