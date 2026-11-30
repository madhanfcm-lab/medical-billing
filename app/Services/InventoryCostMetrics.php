<?php

namespace App\Services;

use App\Enums\InventoryMovementType as T;
use App\Models\InventoryMovement;
use App\Reports\ReportFilters;
use Illuminate\Database\Query\Builder;

/**
 * THE owner of every inventory figure on the profit and loss and the reconciliation (the way ExpenseMetrics owns expenses).
 * Everything is DERIVED from the append-only stock ledger by `occurred_on`, never stored, in integer PAISE; branch and
 * organization scope come from the movement model's global scopes, so a branch figure is a slice of the organization figure
 * and the organization figure is exactly the sum of its branches.
 *
 * Accounting meaning (PLAN section 6): purchases are an ASSET (memo only). Cost reaches the result only when stock leaves for a cost
 * reason: consumed (net of reversals), written off (damaged, expired, adjusted out), counted short (net of counted over), plus the
 * price difference of purchase returns (a gain lowers the cost). Transfers never touch the result. Billed basis only: this is not a payment.
 */
class InventoryCostMetrics
{
    /** @return Builder rows of the ledger inside the period (inclusive days), scoped like every movement query */
    private function inPeriod(ReportFilters $f, ?array $branchIds): Builder
    {
        return $this->base($branchIds)
            ->when($f->from, fn ($q) => $q->where('occurred_on', '>=', $f->from->toDateString()))
            ->when($f->to, fn ($q) => $q->where('occurred_on', '<', $f->to->copy()->addDay()->toDateString()));
    }

    private function base(?array $branchIds): Builder
    {
        return InventoryMovement::query()->toBase()->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds));
    }

    /**
     * Net value moved by each movement type, per branch: [branch_id => [type value => ['n', 'value', 'credit', 'difference']]], all paise (signed).
     *
     * @param  list<int>|null  $branchIds  null = every branch in scope
     * @return array<int, array<string, array{n: int, value: int, credit: int, difference: int}>>
     */
    public function periodByBranch(ReportFilters $f, ?array $branchIds = null): array
    {
        return $this->grouped($this->inPeriod($f, $branchIds));
    }

    /** Stock value per branch at the START of the period (ledger rows dated before it); nothing when the period has no start. @return array<int, int> */
    public function openingByBranch(ReportFilters $f, ?array $branchIds = null): array
    {
        if ($f->from === null) {
            return [];
        }

        return $this->sumPerBranch($this->base($branchIds)->where('occurred_on', '<', $f->from->toDateString()));
    }

    /** Stock value per branch from the ledger up to the end of the period (all history when open ended). @return array<int, int> */
    public function closingByBranch(ReportFilters $f, ?array $branchIds = null): array
    {
        return $this->sumPerBranch($this->base($branchIds)->when($f->to, fn ($q) => $q->where('occurred_on', '<', $f->to->copy()->addDay()->toDateString())));
    }

    /** @return array<int, int> */
    private function sumPerBranch(Builder $q): array
    {
        $out = [];
        foreach ($q->selectRaw('branch_id, SUM(value_change) as v')->groupBy('branch_id')->get() as $r) {
            $out[(int) $r->branch_id] = to_paise($r->v);
        }

        return $out;
    }

    /** @return array<int, array<string, array{n: int, value: int, credit: int, difference: int}>> */
    private function grouped(Builder $q): array
    {
        $out = [];
        $rows = $q->selectRaw('branch_id, type, COUNT(*) as n, SUM(value_change) as v, SUM(credit_value) as c, SUM(price_difference) as d')->groupBy('branch_id', 'type')->get();
        foreach ($rows as $r) {
            $out[(int) $r->branch_id][(string) $r->type] = ['n' => (int) $r->n, 'value' => to_paise($r->v), 'credit' => to_paise($r->c), 'difference' => to_paise($r->d)];
        }

        return $out;
    }

    /** Sum a measure of every branch's rows into one organization figure. @param  array<int, array<string, array<string, int>>>  $byBranch @return array<string, array<string, int>> */
    public function sumBranches(array $byBranch): array
    {
        $out = [];
        foreach ($byBranch as $types) {
            foreach ($types as $type => $m) {
                foreach ($m as $k => $v) {
                    $out[$type][$k] = ($out[$type][$k] ?? 0) + $v;
                }
            }
        }

        return $out;
    }

    /**
     * The "Inventory cost" block of the billed (accrual) column, paise. Positive = a cost.
     *
     * @return array{consumed: int, consumed_gross: int, usage_reversed: int, write_offs: int, count_differences: int, return_difference: int, total: int}
     */
    public function cost(ReportFilters $f, ?array $branchIds = null): array
    {
        $t = $this->sumBranches($this->periodByBranch($f, $branchIds));
        $v = fn (T $type): int => $t[$type->value]['value'] ?? 0;

        $gross = -($v(T::Usage) + $v(T::Dispense));   // medicines dispensed to patients are stock consumed, like usage
        $reversed = $v(T::UsageReversal);
        $writeOffs = -array_sum(array_map($v, T::writeOffs()));
        $count = -($v(T::CorrectionOut) + $v(T::CorrectionIn));
        $difference = $t[T::PurchaseReturn->value]['difference'] ?? 0;
        $consumed = $gross - $reversed;

        return [
            'consumed' => $consumed, 'consumed_gross' => $gross, 'usage_reversed' => $reversed, 'write_offs' => $writeOffs,
            'count_differences' => $count, 'return_difference' => $difference,
            'total' => $consumed + $writeOffs + $count - $difference,
        ];
    }

    /**
     * Lines shown beside the result and never netted: stock received, stock value at the start and end of the period, supplier credit on returns.
     *
     * @return array{purchased: int, opening: int, closing: int, returns_credit: int}
     */
    public function memo(ReportFilters $f, ?array $branchIds = null): array
    {
        $t = $this->sumBranches($this->periodByBranch($f, $branchIds));

        return [
            'purchased' => $t[T::Receipt->value]['value'] ?? 0,
            'opening' => array_sum($this->openingByBranch($f, $branchIds)),
            'closing' => array_sum($this->closingByBranch($f, $branchIds)),
            'returns_credit' => $t[T::PurchaseReturn->value]['credit'] ?? 0,
        ];
    }
}
