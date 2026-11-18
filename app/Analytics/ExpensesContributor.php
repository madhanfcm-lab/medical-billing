<?php

namespace App\Analytics;

use App\Contracts\AnalyticsContributor;
use App\Models\ExpenseCategory;
use App\Reports\ReportFilters;
use App\Services\ExpenseMetrics;
use App\Services\ProfitLossService;

/**
 * Adds "Expenses & profit" to the financial analytics dashboard (Phase 3 seam, listed in config/analytics_modules/expenses.php).
 * Revenue is FinancialMetrics' cash "collected" (through ProfitLossService); expenses are APPROVED expenses only.
 * With a doctor filter the net is NOT shown: revenue would be one doctor's but expenses are the clinic's, which is not a profit.
 */
class ExpensesContributor implements AnalyticsContributor
{
    public function __construct(private readonly ExpenseMetrics $expenses, private readonly ProfitLossService $pnl) {}

    public function key(): string
    {
        return 'expenses';
    }

    public function title(): string
    {
        return 'Expenses & profit (cash basis)';
    }

    public function permission(): ?string
    {
        return 'finance.pnl';
    }

    public function cards(ReportFilters $f): array
    {
        $url = route('expenses.pnl', ['preset' => 'custom', 'from' => $f->from->toDateString(), 'to' => $f->to->toDateString()]);
        $pending = $this->expenses->pending($f);
        $cards = [];

        if ($f->doctorId) {
            return [AnalyticsCard::money('expenses_total', 'Total expenses', $this->expenses->total($f), 'warning', 'bi-receipt-cutoff', 'Approved expenses, clinic-wide. Profit is not shown with a doctor filter: expenses are not split by doctor.', $url)];
        }

        $s = $this->pnl->statement($f);

        return [
            AnalyticsCard::money('expenses_revenue', 'Total revenue (received)', $s['cash']['revenue'], 'success', 'bi-cash-stack', 'Payments received in the period (cash basis), not billed or outstanding amounts', $url),
            AnalyticsCard::money('expenses_total', 'Total expenses', $s['cash']['expenses'], 'warning', 'bi-receipt-cutoff', $s['memo']['expense_count'].' approved expenses; drafts and unapproved entries excluded', route('expenses.index')),
            AnalyticsCard::money('expenses_net', 'Net operating result', $s['cash']['net'], $s['cash']['net'] < 0 ? 'danger' : 'primary', 'bi-graph-up-arrow', 'Received minus approved expenses. Billed basis, after '.money(from_paise($s['accrual']['inventory_cost'])).' inventory cost: '.money(from_paise($s['accrual']['net'])).'. Salary entries ('.money(from_paise($s['memo']['salary_paid'])).') are separate.', $url),
            AnalyticsCard::money('expenses_pending', 'Expenses awaiting approval', $pending['submitted']['paise'], 'secondary', 'bi-hourglass-split', $pending['submitted']['n'].' submitted, not counted above'),
        ];
    }

    public function charts(ReportFilters $f): array
    {
        $out = [];
        if (! $f->doctorId) {
            $group = $f->days() !== null && $f->days() <= 62 ? 'day' : 'month';
            $rows = $this->pnl->trend($f, $group);
            $out[] = new AnalyticsChart('expenses_vs_collected', 'Collected vs approved expenses', 'bar', array_column($rows, 'label'), [
                ['label' => 'Collected', 'data' => array_column($rows, 'collected'), 'color' => '#0d9488'],
                ['label' => 'Expenses', 'data' => array_column($rows, 'expenses'), 'color' => '#f59e0b'],
            ], note: 'Cash basis, by '.$group.': receipts by payment date vs approved expenses by expense date', width: 'full');
        }

        $byCategory = $this->expenses->byCategory($f);
        $names = ExpenseCategory::query()->whereIn('id', array_keys($byCategory))->pluck('name', 'id');
        uasort($byCategory, fn ($a, $b) => $b['paise'] <=> $a['paise']);
        $palette = ['#2563eb', '#f59e0b', '#7c3aed', '#16a34a', '#dc2626', '#0d9488', '#64748b', '#db2777', '#ca8a04'];
        $out[] = new AnalyticsChart('expenses_by_category', 'Expenses by category', 'doughnut',
            array_map(fn ($id) => $names[$id] ?? 'Category #'.$id, array_keys($byCategory)),
            [['label' => 'Approved expenses', 'data' => array_column($byCategory, 'paise'), 'color' => array_slice(array_pad($palette, count($byCategory), '#64748b'), 0, count($byCategory))]],
            note: 'Approved expenses in the period');

        return $out;
    }
}
