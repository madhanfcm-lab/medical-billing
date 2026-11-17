<?php

namespace App\Http\Requests\Inventory;

use App\Support\InventoryQty;
use Illuminate\Foundation\Http\FormRequest;

class PurchaseRequest extends FormRequest
{
    use InventoryLineRules;

    public function authorize(): bool
    {
        return $this->user()->can('inventory.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->dropEmptyLines();
        $this->merge(['receive_now' => $this->boolean('receive_now'), 'tax_amount' => $this->filled('tax_amount') ? $this->input('tax_amount') : 0]);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', org_exists('inventory_suppliers')->whereNull('deleted_at')->where('is_active', true)],
            'supplier_invoice_no' => ['nullable', 'string', 'max:60'],
            'purchase_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'tax_amount' => ['required', 'numeric', 'min:0', 'max:'.InventoryQty::MAX_COST, 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:500'],
            'receive_now' => ['boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
        ] + $this->lineRules(cost: true, lot: true);
    }

    public function messages(): array
    {
        return ['supplier_id.required' => __('Choose the supplier.'), 'supplier_id.exists' => __('Choose an active supplier.'), 'purchase_date.before_or_equal' => 'The purchase date cannot be in the future.'] + $this->lineMessages();
    }
}
