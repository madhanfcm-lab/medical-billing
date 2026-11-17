<?php

namespace App\Reports;

use App\Enums\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Support\InventoryQty;
use App\Support\InventoryScope;
use Illuminate\Database\Eloquent\Builder;

class InventoryMovementReport extends AbstractReport
{
    public function key(): string
    {
        return 'inventory-movements';
    }

    public function title(): string
    {
        return 'Inventory: Stock Movements';
    }

    public function description(): string
    {
        return 'Every stock movement in the period (receipts, usage, adjustments, write-offs, transfers) with the value moved, and totals per type.';
    }

    public function icon(): string
    {
        return 'bi-journal-text';
    }

    public function filters(): array
    {
        return ['period', 'status'];
    }

    public function statusOptions(): array
    {
        return InventoryMovementType::options();
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $type = InventoryMovementType::tryFrom((string) $f->status);
        $base = fn (): Builder => $f->period(InventoryMovement::query()->whereIn('branch_id', InventoryScope::branchIds()), 'occurred_on')
            ->when($type, fn ($q) => $q->where('type', $type->value));

        $by = $base()->selectRaw('type, COUNT(*) as n, SUM(value_change) as value')->groupBy('type')->get();
        $in = $this->sumMoney($by->filter(fn ($r) => (float) $r->value > 0)->pluck('value'));
        $out = $this->sumMoney($by->filter(fn ($r) => (float) $r->value < 0)->map(fn ($r) => -1 * (float) $r->value));

        [$rows, $total] = $this->limited($base()->with(['item', 'branch', 'batch', 'user'])->orderBy('occurred_on')->orderBy('id'), $limit);

        return $this->result($type ? 'Type: '.$type->label() : '', $f, [
            ReportResult::figure('Movements', $by->sum('n')), ReportResult::figure('Value in', $in, 'money'), ReportResult::figure('Value out', $out, 'money'),
        ], [
            new ReportSection('By type', [$this->col('type', 'Type'), $this->col('n', 'Movements', 'int'), $this->col('value', 'Net value', 'money')],
                $by->map(fn ($r) => ['type' => $r->type->label(), 'n' => $r->n, 'value' => $r->value])->all()),
            new ReportSection('Movements', [
                $this->col('date', 'Date', 'date'), $this->col('sku', 'Code'), $this->col('name', 'Item'), $this->col('type', 'Type'), $this->col('quantity', 'Quantity'),
                $this->col('value', 'Value', 'money'), $this->col('balance', 'Balance'), $this->col('branch', 'Branch'), $this->col('batch', 'Batch'), $this->col('reason', 'Reason'), $this->col('user', 'By'),
            ], $rows->map(fn (InventoryMovement $m) => [
                'date' => $m->occurred_on, 'sku' => $m->item->sku, 'name' => $m->item->name, 'type' => $m->type->label(),
                'quantity' => ($m->type->direction() > 0 ? '+' : '-').InventoryQty::show(abs((float) $m->quantity)), 'value' => $m->value_change,
                'balance' => InventoryQty::show($m->balance_after), 'branch' => $m->branch?->name, 'batch' => $m->batch?->label(), 'reason' => $m->reason, 'user' => $m->user?->name,
            ])->all(), null, $total),
        ]);
    }
}
