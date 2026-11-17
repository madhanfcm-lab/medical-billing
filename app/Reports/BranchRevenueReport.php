<?php

namespace App\Reports;

use App\Models\Branch;
use App\Services\FinancialMetrics;

class BranchRevenueReport extends AbstractReport
{
    public function __construct(private readonly FinancialMetrics $metrics) {}

    public function key(): string
    {
        return 'branch-revenue';
    }

    public function title(): string
    {
        return 'Branch-wise Revenue';
    }

    public function description(): string
    {
        return 'Per branch: invoices billed in the period (cancelled excluded), discount given, money received in the period, and what is still unpaid on those invoices. Pick "All branches" at the top to compare branches.';
    }

    public function icon(): string
    {
        return 'bi-buildings';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $billed = $this->metrics->invoicesByBranch($f);
        $collected = $this->metrics->collectedByBranch($f);
        $ids = array_values(array_unique([...array_keys($billed), ...array_keys($collected)]));
        $names = Branch::query()->whereIn('id', $ids)->pluck('name', 'id');

        $rows = collect($ids)->map(fn (int $id) => [
            'branch' => $names[$id] ?? 'Branch #'.$id,
            'invoices' => $billed[$id]['n'] ?? 0,
            'billed' => from_paise($billed[$id]['billed'] ?? 0),
            'discount' => from_paise($billed[$id]['discount'] ?? 0),
            'receipts' => $collected[$id]['n'] ?? 0,
            'collected' => from_paise($collected[$id]['paise'] ?? 0),
            'balance' => from_paise($billed[$id]['balance'] ?? 0),
        ])->sortByDesc(fn ($r) => to_paise($r['billed']))->values();

        $totals = [
            'branch' => 'Total', 'invoices' => $rows->sum('invoices'), 'billed' => $this->sumMoney($rows->pluck('billed')), 'discount' => $this->sumMoney($rows->pluck('discount')),
            'receipts' => $rows->sum('receipts'), 'collected' => $this->sumMoney($rows->pluck('collected')), 'balance' => $this->sumMoney($rows->pluck('balance')),
        ];

        return $this->result('Billed by invoice date; collected by receipt date', $f, [
            ReportResult::figure('Billed', $totals['billed'], 'money'),
            ReportResult::figure('Collected', $totals['collected'], 'money'),
            ReportResult::figure('Unpaid on these invoices', $totals['balance'], 'money'),
            ReportResult::figure('Discount given', $totals['discount'], 'money'),
        ], [new ReportSection('Revenue by branch', [
            $this->col('branch', 'Branch'), $this->col('invoices', 'Invoices', 'int'), $this->col('billed', 'Billed', 'money'), $this->col('discount', 'Discount', 'money'),
            $this->col('receipts', 'Receipts', 'int'), $this->col('collected', 'Collected', 'money'), $this->col('balance', 'Unpaid', 'money'),
        ], $rows->all(), $totals)]);
    }
}
