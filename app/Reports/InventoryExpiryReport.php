<?php

namespace App\Reports;

use App\Models\InventoryBatch;
use App\Services\InventoryAlertService;
use App\Services\InventoryStockService;
use App\Support\InventoryQty;

class InventoryExpiryReport extends AbstractReport
{
    public function key(): string
    {
        return 'inventory-expiry';
    }

    public function title(): string
    {
        return 'Inventory: Expired and Expiring Stock';
    }

    public function description(): string
    {
        return 'Batches with stock left that have expired or expire within the warning window set in Stock settings.';
    }

    public function icon(): string
    {
        return 'bi-calendar-x';
    }

    public function filters(): array
    {
        return [];
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $days = app(InventoryStockService::class)->expiryWarningDays();
        $rows = app(InventoryAlertService::class)->expiring(null, $days);
        $expired = $rows->filter(fn (InventoryBatch $b) => $b->isExpired())->count();
        $shown = $limit === null ? $rows : $rows->take($limit);

        return $this->result('As of '.format_date(today())." · warning window {$days} days", $f, [
            ReportResult::figure('Expired batches', $expired), ReportResult::figure('Expiring soon', $rows->count() - $expired),
        ], [
            new ReportSection('Batches', [
                $this->col('sku', 'Code'), $this->col('name', 'Item'), $this->col('batch', 'Batch'), $this->col('branch', 'Branch'),
                $this->col('expiry', 'Expiry', 'date'), $this->col('days', 'Days left', 'int'), $this->col('status', 'Status'), $this->col('quantity', 'Quantity'), $this->col('unit', 'Unit'),
            ], $shown->map(fn (InventoryBatch $b) => [
                'sku' => $b->item->sku, 'name' => $b->item->name, 'batch' => $b->batch_no, 'branch' => $b->branch?->name, 'expiry' => $b->expiry_date,
                'days' => (int) today()->diffInDays($b->expiry_date, false), 'status' => $b->isExpired() ? 'Expired' : 'Expiring soon',
                'quantity' => InventoryQty::show($b->quantity), 'unit' => $b->item->unit,
            ])->values()->all(), null, $rows->count(), 'No stock is expired or close to expiry.'),
        ]);
    }
}
