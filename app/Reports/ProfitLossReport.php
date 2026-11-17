<?php

namespace App\Reports;

class ProfitLossReport extends ExpenseReport
{
    public function key(): string
    {
        return 'profit-loss';
    }

    public function title(): string
    {
        return 'Profit & Loss Summary';
    }

    public function description(): string
    {
        return 'Revenue minus approved expenses on a cash basis (money received) and, beside it, on a billed (accrual) basis, with receivables, salary entries and unapproved expenses listed separately.';
    }

    public function icon(): string
    {
        return 'bi-graph-up-arrow';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $s = $this->pnl->statement($f);
        $c = $s['cash'];
        $a = $s['accrual'];
        $m = $s['memo'];
        $row = fn (string $line, int $cash, int $acc) => ['line' => $line, 'cash' => from_paise($cash), 'accrual' => from_paise($acc)];

        $statement = [
            $row('Revenue (cash = payments received; accrual = non-cancelled invoices billed)', $c['revenue'], $a['revenue']),
            $row('Less: approved expenses', $c['expenses'], $a['expenses']),
        ];
        $memo = [
            ['item' => 'Outstanding receivables today (snapshot, not netted)', 'amount' => from_paise($m['outstanding'])],
            ['item' => 'EMI payments received (already inside cash revenue)', 'amount' => from_paise($c['emi_receipts'])],
            ['item' => 'Salary payments (Salary module, not in expenses)', 'amount' => from_paise($m['salary_paid'])],
            ['item' => 'Cash result after salary payments', 'amount' => from_paise($m['cash_net_after_salary'])],
            ['item' => 'Draft expenses (excluded)', 'amount' => from_paise($m['pending']['draft']['paise'])],
            ['item' => 'Submitted, awaiting approval (excluded)', 'amount' => from_paise($m['pending']['submitted']['paise'])],
            ['item' => 'Rejected expenses (excluded)', 'amount' => from_paise($m['pending']['rejected']['paise'])],
        ];

        return $this->result('Cash basis (headline) and accrual basis shown side by side; expenses = approved only', $f, [
            ReportResult::figure('Revenue received (cash)', from_paise($c['revenue']), 'money'),
            ReportResult::figure('Approved expenses', from_paise($c['expenses']), 'money'),
            ReportResult::figure('Net operating result (cash)', from_paise($c['net']), 'money'),
            ReportResult::figure('Net on billed basis', from_paise($a['net']), 'money'),
        ], [
            new ReportSection('Profit and loss', [$this->col('line', 'Line'), $this->col('cash', 'Cash basis', 'money'), $this->col('accrual', 'Accrual (billed)', 'money')], $statement,
                ['line' => 'Net operating result', 'cash' => from_paise($c['net']), 'accrual' => from_paise($a['net'])]),
            new ReportSection('For information (not part of the result)', [$this->col('item', 'Item'), $this->col('amount', 'Amount', 'money')], $memo),
        ]);
    }
}
