<?php

namespace App\Reports;

class ExpenseCategoryReport extends ExpenseReport
{
    public function key(): string
    {
        return 'expenses-by-category';
    }

    public function title(): string
    {
        return 'Category-wise Expenses';
    }

    public function description(): string
    {
        return 'Approved expenses grouped by category, with the number of entries and each category\'s share of the total.';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $by = $this->expenses->byCategory($f);
        $names = $this->categoryNames();
        uasort($by, fn ($a, $b) => $b['paise'] <=> $a['paise']);
        $total = $this->expenses->total($f);

        $rows = [];
        foreach ($by as $id => $r) {
            $rows[] = ['category' => $names[$id] ?? 'Category #'.$id, 'n' => $r['n'], 'amount' => from_paise($r['paise']), 'share' => $this->share($r['paise'], $total)];
        }

        return $this->result(self::BASIS, $f, [
            ReportResult::figure('Total approved expenses', from_paise($total), 'money'),
            ReportResult::figure('Categories used', count($rows)),
            ReportResult::figure('Largest category', $rows[0]['category'] ?? '—', 'text'),
        ], [new ReportSection('By category', [
            $this->col('category', 'Category'), $this->col('n', 'Entries', 'int'), $this->col('amount', 'Amount', 'money'), $this->col('share', 'Share'),
        ], $rows, ['category' => 'Total', 'n' => array_sum(array_column($rows, 'n')), 'amount' => from_paise($total), 'share' => $total > 0 ? '100.0%' : '0.0%'])]);
    }
}
