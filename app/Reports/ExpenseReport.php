<?php

namespace App\Reports;

use App\Models\Branch;
use App\Models\ExpenseCategory;
use App\Services\ExpenseMetrics;
use App\Services\FinancialMetrics;
use App\Services\ProfitLossService;

/**
 * Shared base of the expense reports. Every one counts APPROVED expenses only, by expense date, and says so in its
 * subtitle (the accounting basis is part of the report, not a footnote).
 */
abstract class ExpenseReport extends AbstractReport
{
    public const BASIS = 'Approved expenses by expense date';

    public function __construct(
        protected readonly ExpenseMetrics $expenses,
        protected readonly FinancialMetrics $revenue,
        protected readonly ProfitLossService $pnl,
    ) {}

    public function icon(): string
    {
        return 'bi-receipt-cutoff';
    }

    public function filters(): array
    {
        return ['period'];
    }

    /** @return array<int, string> */
    protected function categoryNames(): array
    {
        return ExpenseCategory::query()->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    protected function branchNames(): array
    {
        return Branch::query()->pluck('name', 'id')->all();
    }

    protected function share(int $part, int $total): string
    {
        return $total > 0 ? number_format($part / $total * 100, 1).'%' : '0.0%';
    }
}
