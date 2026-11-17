<?php

namespace App\Reports;

use App\Services\InventoryAlertService;
use App\Support\InventoryQty;

class InventoryStockReport extends AbstractReport
{
    public function key(): string
    {
        return 'inventory-stock';
    }

    public function title(): string
    {
        return 'Inventory: Stock and Valuation';
    }

    public function description(): string
    {
        return 'What is on the shelf in each branch right now, at moving weighted average cost, with the total stock value.';
    }

    public function icon(): string
    {
        return 'bi-boxes';
    }

    public function filters(): array
    {
        return [];
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $rows = app(InventoryAlertService::class)->valuation();
        $total = $this->sumMoney($rows->pluck('value'));
        $shown = $limit === null ? $rows : $rows->take($limit);

        return $this->result('As of '.format_date(today()).' · weighted average cost', $f, [
            ReportResult::figure('Stock value', $total, 'money'),
            ReportResult::figure('Item lines in stock', $rows->count()),
        ], [
            new ReportSection('Stock on hand', [
                $this->col('sku', 'Code'), $this->col('name', 'Item'), $this->col('category', 'Category'), $this->col('branch', 'Branch'),
                $this->col('quantity', 'Quantity'), $this->col('unit', 'Unit'), $this->col('avg_cost', 'Average cost', 'money'), $this->col('value', 'Value', 'money'),
            ], $shown->map(fn ($r) => [
                'sku' => $r->sku, 'name' => $r->name, 'category' => $r->category, 'branch' => $r->branch,
                'quantity' => InventoryQty::show($r->quantity), 'unit' => $r->unit, 'avg_cost' => $r->avg_cost, 'value' => $r->value,
            ])->values()->all(), ['name' => 'Total', 'value' => $total], $rows->count()),
        ]);
    }
}
