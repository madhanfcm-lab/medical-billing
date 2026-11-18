<?php

namespace App\Services;

use App\Reports\ReportFilters;
use Illuminate\Support\Carbon;

/**
 * Profit and loss. It only COMBINES figures owned elsewhere: revenue from FinancialMetrics, expenses from ExpenseMetrics.
 * All values are integer paise.
 *
 * Two bases are always shown side by side and never mixed:
 *  - CASH (headline, "Net operating result"): revenue = receipts by payment_date (FinancialMetrics::collected, the
 *    same "revenue" the Phase 3 dashboard charts) minus approved expenses by expense_date.
 *  - ACCRUAL (billed): revenue = grand_total of non-cancelled invoices by invoice_date (FinancialMetrics::invoiceTotals)
 *    minus the same approved expenses. Billed money may not be received yet.
 * The billed column also carries the "Inventory cost" block (InventoryCostMetrics: stock consumed net of reversals, write-offs, count
 * differences, purchase-return price difference, from the stock ledger). It is a cost of stock USED, not a payment, so the CASH column is
 * never changed by it. Purchases are an asset and appear only as memo lines.
 * Memo lines are never netted: outstanding receivables (a snapshot of today, not period based), EMI collections already
 * inside collected, pending (unapproved) expenses, and salary payments recorded in the Salary module.
 */
class ProfitLossService
{
    public function __construct(private readonly FinancialMetrics $revenue, private readonly ExpenseMetrics $expenses, private readonly InventoryCostMetrics $inventory) {}

    /** @return array<string, mixed> */
    public function statement(ReportFilters $f): array
    {
        $collected = $this->revenue->collected($f);
        $byType = $this->revenue->collectedByType($f);
        $billed = $this->revenue->invoiceTotals($f)['billed'];
        $expenses = $this->expenses->total($f);
        $salary = $this->expenses->salaryPaid($f);
        $inventory = $this->inventory->cost($f);
        $stock = $this->inventory->memo($f);

        return [
            'cash' => ['revenue' => $collected, 'invoice_receipts' => $byType['invoice']['paise'], 'emi_receipts' => $byType['emi']['paise'], 'expenses' => $expenses, 'net' => $collected - $expenses],
            'accrual' => ['revenue' => $billed, 'expenses' => $expenses, 'inventory_cost' => $inventory['total'], 'net' => $billed - $expenses - $inventory['total']],
            'inventory' => $inventory + ['stock' => $stock],
            'memo' => [
                'outstanding' => $this->revenue->outstanding()['total'],   // as of today
                'pending' => $this->expenses->pending($f),
                'salary_paid' => $salary,
                'cash_net_after_salary' => $collected - $expenses - $salary,
                'expense_count' => $this->expenses->count($f),
                'stock_purchased' => $stock['purchased'],
                'stock_opening' => $stock['opening'],
                'stock_closing' => $stock['closing'],
                'purchase_returns_credit' => $stock['returns_credit'],
            ],
        ];
    }

    /**
     * Per day / month / year: cash collected vs approved expenses.
     *
     * @return list<array{key: string, label: string, collected: int, expenses: int, net: int}>
     */
    public function trend(ReportFilters $f, string $group = 'month'): array
    {
        $len = ['day' => 10, 'month' => 7, 'year' => 4][$group] ?? 7;
        $rows = [];
        foreach ($this->revenue->collectedByDay($f) as $day => $paise) {
            $k = substr($day, 0, $len);
            $rows[$k]['collected'] = ($rows[$k]['collected'] ?? 0) + $paise;
        }
        foreach ($this->expenses->byDay($f) as $day => $paise) {
            $k = substr($day, 0, $len);
            $rows[$k]['expenses'] = ($rows[$k]['expenses'] ?? 0) + $paise;
        }
        ksort($rows);

        $out = [];
        foreach ($rows as $k => $r) {
            $c = $r['collected'] ?? 0;
            $e = $r['expenses'] ?? 0;
            $out[] = ['key' => $k, 'label' => $this->label($k, $group), 'collected' => $c, 'expenses' => $e, 'net' => $c - $e];
        }

        return $out;
    }

    private function label(string $key, string $group): string
    {
        return match ($group) {
            'day' => format_date($key),
            'month' => Carbon::parse($key.'-01')->format('M Y'),
            default => $key,
        };
    }
}
