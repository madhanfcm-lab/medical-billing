<?php

namespace App\Reports;

class ExpenseVsCollectionReport extends ExpenseReport
{
    public function key(): string
    {
        return 'expense-vs-collection';
    }

    public function title(): string
    {
        return 'Expense vs Collection';
    }

    public function description(): string
    {
        return 'Cash received (payments by payment date) against approved expenses (by expense date), per month and per branch. Billed and outstanding amounts are not part of this report.';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $trend = $this->pnl->trend($f, 'month');
        $collected = $this->revenue->collected($f);
        $spent = $this->expenses->total($f);

        $monthRows = array_map(fn ($r) => ['period' => $r['label'], 'collected' => from_paise($r['collected']), 'expenses' => from_paise($r['expenses']), 'net' => from_paise($r['net'])], $trend);

        $cBranch = $this->revenue->collectedByBranch($f);
        $eBranch = $this->expenses->byBranch($f);
        $names = $this->branchNames();
        $ids = array_values(array_unique([...array_keys($cBranch), ...array_keys($eBranch)]));
        $branchRows = array_map(function ($id) use ($cBranch, $eBranch, $names) {
            $c = $cBranch[$id]['paise'] ?? 0;
            $e = $eBranch[$id]['paise'] ?? 0;

            return ['branch' => $names[$id] ?? 'Branch #'.$id, 'collected' => from_paise($c), 'expenses' => from_paise($e), 'net' => from_paise($c - $e)];
        }, $ids);

        $cols = fn (string $first, string $label) => [$this->col($first, $label), $this->col('collected', 'Collected', 'money'), $this->col('expenses', 'Approved expenses', 'money'), $this->col('net', 'Net (cash)', 'money')];
        $tot = fn (string $first) => [$first => 'Total', 'collected' => from_paise($collected), 'expenses' => from_paise($spent), 'net' => from_paise($collected - $spent)];

        return $this->result('Cash basis: payments received by payment date vs. '.strtolower(self::BASIS), $f, [
            ReportResult::figure('Collected (cash)', from_paise($collected), 'money'),
            ReportResult::figure('Approved expenses', from_paise($spent), 'money'),
            ReportResult::figure('Net (cash)', from_paise($collected - $spent), 'money'),
        ], [
            new ReportSection('By month', $cols('period', 'Month'), $monthRows, $tot('period')),
            new ReportSection('By branch', $cols('branch', 'Branch'), $branchRows, $tot('branch')),
        ]);
    }
}
