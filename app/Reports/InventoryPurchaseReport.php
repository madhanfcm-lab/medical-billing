<?php

namespace App\Reports;

use App\Enums\InventoryPurchaseStatus;
use App\Models\InventoryPurchase;
use App\Support\InventoryScope;
use Illuminate\Database\Eloquent\Builder;

class InventoryPurchaseReport extends AbstractReport
{
    public function key(): string
    {
        return 'inventory-purchases';
    }

    public function title(): string
    {
        return 'Inventory: Purchases';
    }

    public function description(): string
    {
        return 'Purchase entries dated in the period, in total and per supplier. Cancelled purchases are listed but not counted in the totals.';
    }

    public function icon(): string
    {
        return 'bi-cart-check';
    }

    public function filters(): array
    {
        return ['period', 'status'];
    }

    public function statusOptions(): array
    {
        return InventoryPurchaseStatus::options();
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $status = InventoryPurchaseStatus::tryFrom((string) $f->status);
        $base = fn (): Builder => $f->period(InventoryPurchase::query()->whereIn('branch_id', InventoryScope::branchIds()), 'purchase_date')
            ->when($status, fn ($q) => $q->where('status', $status->value));
        $counted = fn (): Builder => $base()->where('status', '!=', InventoryPurchaseStatus::Cancelled->value);

        $subtotal = $this->sumMoney([$counted()->sum('subtotal')]);
        $tax = $this->sumMoney([$counted()->sum('tax_amount')]);
        $total = $this->sumMoney([$counted()->sum('total_amount')]);

        $per = $counted()->with('supplier')->selectRaw('supplier_id, COUNT(*) as n, SUM(total_amount) as total')->groupBy('supplier_id')->orderByDesc('total')->get();
        [$rows, $rowTotal] = $this->limited($base()->with(['supplier', 'branch'])->orderBy('purchase_date')->orderBy('id'), $limit);

        return $this->result($status ? 'Status: '.$status->label() : '', $f, [
            ReportResult::figure('Purchases', $counted()->count()), ReportResult::figure('Total purchased', $total, 'money'), ReportResult::figure('Tax included', $tax, 'money'),
        ], [
            new ReportSection('By supplier', [$this->col('supplier', 'Supplier'), $this->col('n', 'Purchases', 'int'), $this->col('total', 'Total', 'money')],
                $per->map(fn ($r) => ['supplier' => $r->supplier?->name, 'n' => $r->n, 'total' => $r->total])->all(), ['supplier' => 'Total', 'total' => $total]),
            new ReportSection('Purchases', [
                $this->col('date', 'Date', 'date'), $this->col('number', 'Number'), $this->col('supplier', 'Supplier'), $this->col('invoice', 'Supplier invoice'), $this->col('branch', 'Branch'),
                $this->col('status', 'Status'), $this->col('subtotal', 'Subtotal', 'money'), $this->col('tax', 'Tax', 'money'), $this->col('total', 'Total', 'money'),
            ], $rows->map(fn (InventoryPurchase $p) => [
                'date' => $p->purchase_date, 'number' => $p->purchase_number, 'supplier' => $p->supplier?->name, 'invoice' => $p->supplier_invoice_no, 'branch' => $p->branch?->name,
                'status' => $p->status->label(), 'subtotal' => $p->subtotal, 'tax' => $p->tax_amount, 'total' => $p->total_amount,
            ])->all(), ['date' => 'Total (excl. cancelled)', 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $total], $rowTotal),
        ]);
    }
}
