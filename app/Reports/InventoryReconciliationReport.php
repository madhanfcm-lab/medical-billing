<?php

namespace App\Reports;

use App\Enums\InventoryMovementType as T;
use App\Models\InventoryMovement;
use App\Services\InventoryCostMetrics;
use App\Support\InventoryQty;
use App\Support\InventoryScope;
use Illuminate\Support\Facades\DB;

/**
 * Proves the stock value adds up: opening + receipts + additions + counts over + usage reversals (+ transfers in) - purchase returns
 * - consumption - write-offs - counts short (- transfers out) = closing, per branch and for the organization, for any period. The
 * closing figure is then compared with the stock table's own balance (rolled back to the end of the period); any difference is flagged,
 * and the items whose balance differs from their ledger are listed. All figures are derived from the append-only ledger.
 */
class InventoryReconciliationReport extends AbstractReport
{
    public function key(): string
    {
        return 'inventory-reconciliation';
    }

    public function title(): string
    {
        return 'Inventory: Reconciliation';
    }

    public function description(): string
    {
        return 'Opening stock value + purchases received + additions + counts over + usage reversals - purchase returns - consumption - write-offs - counts short (transfers shown per branch) = closing stock value, per branch and for the clinic, checked against the stock table. Any mismatch is flagged.';
    }

    public function icon(): string
    {
        return 'bi-calculator';
    }

    public function permission(): ?string
    {
        return 'inventory.view';
    }

    /** The equation's lines in order: label => movement types (their signed value_change is added). @return array<string, list<T>> */
    private function lines(): array
    {
        return [
            'Receipts (purchases received)' => [T::Receipt],
            'Additions (opening / found stock)' => [T::AdjustmentIn],
            'Counts over' => [T::CorrectionIn],
            'Usage reversals' => [T::UsageReversal],
            'Transfers in' => [T::TransferIn],
            'Transfers out' => [T::TransferOut],
            'Purchase returns (carrying value)' => [T::PurchaseReturn],
            'Consumption' => [T::Usage],
            'Write-offs (damaged, expired, removed)' => [T::Damaged, T::Expired, T::AdjustmentOut],
            'Counts short' => [T::CorrectionOut],
        ];
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $metrics = app(InventoryCostMetrics::class);
        $branches = InventoryScope::branches();
        $ids = $branches->pluck('id')->map(fn ($i) => (int) $i)->all();

        $period = $metrics->periodByBranch($f, $ids);
        $opening = $metrics->openingByBranch($f, $ids);
        $through = $metrics->closingByBranch($f, $ids);
        $all = $metrics->closingByBranch(new ReportFilters, $ids);
        $table = [];
        foreach (DB::table('inventory_stocks')->whereIn('branch_id', $ids)->selectRaw('branch_id, SUM(value) as v')->groupBy('branch_id')->get() as $r) {
            $table[(int) $r->branch_id] = to_paise($r->v);
        }

        // one column per branch, then the clinic total
        $cols = [$this->col('line', 'Line')];
        $per = [];
        foreach ($branches as $b) {
            $cols[] = $this->col('b'.$b->id, $b->name, 'money');
            $per['b'.$b->id] = $this->column((int) $b->id, $period, $opening, $through, $all, $table);
        }
        if ($branches->count() !== 1) {
            $cols[] = $this->col('total', 'All branches', 'money');
        }
        $per['total'] = $this->total($per);

        $rows = [];
        $add = function (string $label, string $key) use (&$rows, $per) {
            $row = ['line' => $label];
            foreach ($per as $col => $c) {
                $row[$col] = from_paise($c[$key]);
            }
            $rows[] = $row;
        };
        $add('Opening stock value', 'opening');
        foreach (array_keys($this->lines()) as $i => $label) {
            $add($label, 'l'.$i);
        }
        $add('Closing stock value (opening plus the lines above)', 'closing');

        $check = [];
        foreach ($per as $col => $c) {
            $check[] = [
                'scope' => $col === 'total' ? 'All branches' : $branches->firstWhere('id', (int) substr($col, 1))->name, 'closing' => from_paise($c['closing']),
                'stock' => from_paise($c['expected']), 'difference' => from_paise($c['difference']), 'result' => $c['difference'] === 0 ? 'Matches' : 'MISMATCH',
            ];
        }
        $mismatch = collect($per)->contains(fn ($c) => $c['difference'] !== 0);

        $sections = [
            new ReportSection('Stock value reconciliation', $cols, $rows),
            new ReportSection('Check against the stock table (any difference is flagged)', [
                $this->col('scope', 'Branch'), $this->col('closing', 'Closing value from the history', 'money'), $this->col('stock', 'Stock table value at the end of the period', 'money'),
                $this->col('difference', 'Difference', 'money'), $this->col('result', 'Result'),
            ], $check),
        ];

        $diffs = $this->itemDifferences($ids);
        if ($diffs !== []) {
            $mismatch = true;
            $sections[] = new ReportSection('Items whose stock balance differs from their ledger', [
                $this->col('branch', 'Branch'), $this->col('item', 'Item'), $this->col('stock_qty', 'Stock quantity'), $this->col('ledger_qty', 'Ledger quantity'),
                $this->col('stock_value', 'Stock value', 'money'), $this->col('ledger_value', 'Ledger value', 'money'),
            ], $diffs);
        }

        $t = $per['total'];

        return $this->result('From the stock ledger by movement date · moving average cost', $f, [
            ReportResult::figure('Opening stock value', from_paise($t['opening']), 'money'),
            ReportResult::figure('Closing stock value', from_paise($t['closing']), 'money'),
            ReportResult::figure('Reconciliation', $mismatch ? 'MISMATCH' : 'Matches', 'text'),
        ], $sections);
    }

    /** @return array<string, int> */
    private function column(int $branchId, array $period, array $opening, array $through, array $all, array $table): array
    {
        $c = ['opening' => $opening[$branchId] ?? 0];
        foreach (array_values($this->lines()) as $i => $types) {
            $c['l'.$i] = array_sum(array_map(fn (T $t) => $period[$branchId][$t->value]['value'] ?? 0, $types));
        }
        $c['closing'] = $c['opening'] + array_sum(array_filter($c, fn ($k) => str_starts_with($k, 'l'), ARRAY_FILTER_USE_KEY));
        // what the stock table held at the end of the period = its balance now, less ledger rows dated after the period
        $c['expected'] = ($table[$branchId] ?? 0) - (($all[$branchId] ?? 0) - ($through[$branchId] ?? 0));
        $c['difference'] = $c['closing'] - $c['expected'];

        return $c;
    }

    /** @param  array<string, array<string, int>>  $per @return array<string, int> */
    private function total(array $per): array
    {
        $t = [];
        foreach ($per as $c) {
            foreach ($c as $k => $v) {
                $t[$k] = ($t[$k] ?? 0) + $v;
            }
        }

        return $t === [] ? ['opening' => 0, 'closing' => 0, 'expected' => 0, 'difference' => 0] : $t;
    }

    /** Items where the cached balance (quantity or value) is not what the whole ledger adds up to. @param  list<int>  $ids @return list<array<string, mixed>> */
    private function itemDifferences(array $ids): array
    {
        $ledger = [];
        foreach (InventoryMovement::query()->toBase()->whereIn('branch_id', $ids)->selectRaw('branch_id, item_id, SUM(quantity) as q, SUM(value_change) as v')->groupBy('branch_id', 'item_id')->get() as $r) {
            $ledger[$r->branch_id.'-'.$r->item_id] = [InventoryQty::milli($r->q), to_paise($r->v)];
        }
        $out = [];
        $stocks = DB::table('inventory_stocks as s')->join('inventory_items as i', 'i.id', '=', 's.item_id')->join('branches as b', 'b.id', '=', 's.branch_id')
            ->whereIn('s.branch_id', $ids)->orderBy('b.name')->orderBy('i.name')->get(['s.branch_id', 's.item_id', 's.quantity', 's.value', 'i.name', 'b.name as branch']);
        foreach ($stocks as $s) {
            [$q, $v] = $ledger[$s->branch_id.'-'.$s->item_id] ?? [0, 0];
            if (InventoryQty::milli($s->quantity) !== $q || to_paise($s->value) !== $v) {
                $out[] = ['branch' => $s->branch, 'item' => $s->name, 'stock_qty' => InventoryQty::show($s->quantity), 'ledger_qty' => InventoryQty::show(InventoryQty::column($q)),
                    'stock_value' => $s->value, 'ledger_value' => from_paise($v)];
            }
        }

        return $out;
    }
}
