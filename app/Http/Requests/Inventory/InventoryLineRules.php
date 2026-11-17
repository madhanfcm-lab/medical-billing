<?php

namespace App\Http\Requests\Inventory;

use App\Support\InventoryQty;

/** Validation shared by every form that lists items and quantities (usage, purchases, transfers). */
trait InventoryLineRules
{
    /** @return array<string, list<mixed>> rules for lines.*.item_id and lines.*.quantity (and, optionally, cost and lot fields) */
    protected function lineRules(string $prefix = 'lines.*.', bool $cost = false, bool $lot = false, bool $activeOnly = true): array
    {
        $item = org_exists('inventory_items')->whereNull('deleted_at');
        if ($activeOnly) {
            $item = $item->where('is_active', true);
        }

        $rules = [
            $prefix.'item_id' => ['required', 'integer', $item],
            $prefix.'quantity' => ['required', 'numeric', 'gt:0', 'max:'.InventoryQty::MAX_LINE, 'decimal:0,3'],
        ];
        if ($cost) {
            $rules[$prefix.'unit_cost'] = ['required', 'numeric', 'min:0', 'max:'.InventoryQty::MAX_COST, 'decimal:0,2'];
        }
        if ($lot) {
            $rules[$prefix.'batch_no'] = ['nullable', 'string', 'max:60'];
            $rules[$prefix.'expiry_date'] = ['nullable', 'date_format:Y-m-d'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    protected function lineMessages(): array
    {
        return [
            'lines.required' => 'Add at least one item.',
            'lines.min' => 'Add at least one item.',
            'lines.max' => 'Too many lines: split this into two entries.',
            'lines.*.item_id.required' => 'Choose an item on every line.',
            'lines.*.item_id.exists' => 'One of the chosen items is not available.',
            'lines.*.quantity.required' => 'Enter a quantity on every line.',
            'lines.*.quantity.gt' => 'Quantities must be more than zero.',
            'lines.*.quantity.decimal' => 'A quantity can have at most 3 decimal places.',
            'lines.*.unit_cost.required' => 'Enter the cost per unit on every line.',
            'lines.*.unit_cost.decimal' => 'A cost can have at most 2 decimal places.',
        ];
    }

    /** Drop blank rows the form may post (an untouched extra line), then re-index. */
    protected function dropEmptyLines(): void
    {
        $lines = collect((array) $this->input('lines'))
            ->filter(fn ($l) => is_array($l) && (filled($l['item_id'] ?? null) || filled($l['quantity'] ?? null)))->values()->all();
        $this->merge(['lines' => $lines]);
    }
}
