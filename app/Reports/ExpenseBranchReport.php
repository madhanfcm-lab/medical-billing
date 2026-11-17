<?php

namespace App\Reports;

class ExpenseBranchReport extends ExpenseReport
{
    public function key(): string
    {
        return 'expenses-by-branch';
    }

    public function title(): string
    {
        return 'Branch-wise Expenses';
    }

    public function description(): string
    {
        return 'Approved expenses per branch (use the branch picker for "All branches" to compare).';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $by = $this->expenses->byBranch($f);
        $names = $this->branchNames();
        uasort($by, fn ($a, $b) => $b['paise'] <=> $a['paise']);
        $total = $this->expenses->total($f);

        $rows = [];
        foreach ($by as $id => $r) {
            $rows[] = ['branch' => $names[$id] ?? 'Branch #'.$id, 'n' => $r['n'], 'amount' => from_paise($r['paise']), 'share' => $this->share($r['paise'], $total)];
        }

        return $this->result(self::BASIS, $f, [
            ReportResult::figure('Total approved expenses', from_paise($total), 'money'),
            ReportResult::figure('Branches with expenses', count($rows)),
        ], [new ReportSection('By branch', [
            $this->col('branch', 'Branch'), $this->col('n', 'Entries', 'int'), $this->col('amount', 'Amount', 'money'), $this->col('share', 'Share'),
        ], $rows, ['branch' => 'Total', 'n' => array_sum(array_column($rows, 'n')), 'amount' => from_paise($total), 'share' => $total > 0 ? '100.0%' : '0.0%'])]);
    }
}
