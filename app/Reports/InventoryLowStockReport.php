<?php

namespace App\Reports;

use App\Services\InventoryAlertService;
use App\Support\InventoryQty;

class InventoryLowStockReport extends AbstractReport
{
    public function key(): string
    {
        return 'inventory-low-stock';
    }

    public function title(): string
    {
        return 'Inventory: Low Stock';
    }

    public function description(): string
    {
        return 'Active items at or below their minimum level, per branch, with how much is needed to get back to the minimum.';
    }

    public function icon(): string
    {
        return 'bi-exclamation-triangle';
    }

    public function filters(): array
    {
        return [];
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $rows = app(InventoryAlertService::class)->lowStock();
        $shown = $limit === null ? $rows : $rows->take($limit);

        return $this->result('As of '.format_date(today()), $f, [ReportResult::figure('Items below minimum', $rows->count())], [
            new ReportSection('Low stock', [
                $this->col('sku', 'Code'), $this->col('name', 'Item'), $this->col('category', 'Category'), $this->col('branch', 'Branch'),
                $this->col('quantity', 'In stock'), $this->col('min', 'Minimum'), $this->col('short', 'Short by'), $this->col('unit', 'Unit'),
            ], $shown->map(fn ($r) => [
                'sku' => $r->item->sku, 'name' => $r->item->name, 'category' => $r->item->category?->name, 'branch' => $r->branch->name,
                'quantity' => InventoryQty::show($r->quantity), 'min' => InventoryQty::show($r->min_stock),
                'short' => InventoryQty::show(max(0, (float) $r->min_stock - (float) $r->quantity)), 'unit' => $r->item->unit,
            ])->values()->all(), null, $rows->count(), 'Nothing is below its minimum level.'),
        ]);
    }
}
