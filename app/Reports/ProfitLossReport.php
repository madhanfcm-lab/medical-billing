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
        return 'Revenue minus approved expenses on a cash basis (money received) and, beside it, on a billed (accrual) basis that also deducts the Inventory cost (stock used, from the stock history), with stock purchased, stock values, receivables, salary entries and unapproved expenses listed separately.';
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
        $i = $s['inventory'];
        $row = fn (string $line, int $cash, int $acc) => ['line' => $line, 'cash' => from_paise($cash), 'accrual' => from_paise($acc)];

        $statement = [
            $row('Revenue (cash = payments received; accrual = non-cancelled invoices billed)', $c['revenue'], $a['revenue']),
            $row('Less: approved expenses', $c['expenses'], $a['expenses']),
            ['line' => 'Less: Inventory cost (stock used; not a payment, so not in the cash basis)', 'cash' => null, 'accrual' => from_paise($a['inventory_cost'])],
            ['line' => '    Inventory consumed (net of reversals)', 'cash' => null, 'accrual' => from_paise($i['consumed'])],
            ['line' => '    Write-offs (damaged, expired, removed)', 'cash' => null, 'accrual' => from_paise($i['write_offs'])],
            ['line' => '    Count differences (short less over)', 'cash' => null, 'accrual' => from_paise($i['count_differences'])],
            ['line' => '    Purchase return price difference (gain lowers the cost)', 'cash' => null, 'accrual' => from_paise(-$i['return_difference'])],
        ];
        $memo = [
            ['item' => 'Stock purchased in the period (value received; an asset, not a cost)', 'amount' => from_paise($m['stock_purchased'])],
            ['item' => 'Stock value at the start of the period', 'amount' => from_paise($m['stock_opening'])],
            ['item' => 'Stock value at the end of the period', 'amount' => from_paise($m['stock_closing'])],
            ['item' => 'Purchase returns (supplier credit value)', 'amount' => from_paise($m['purchase_returns_credit'])],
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
            ReportResult::figure('Inventory cost (billed basis)', from_paise($a['inventory_cost']), 'money'),
            ReportResult::figure('Net on billed basis', from_paise($a['net']), 'money'),
        ], [
            new ReportSection('Profit and loss', [$this->col('line', 'Line'), $this->col('cash', 'Cash basis', 'money'), $this->col('accrual', 'Accrual (billed)', 'money')], $statement,
                ['line' => 'Net operating result', 'cash' => from_paise($c['net']), 'accrual' => from_paise($a['net'])]),
            new ReportSection('For information (not part of the result)', [$this->col('item', 'Item'), $this->col('amount', 'Amount', 'money')], $memo),
        ]);
    }
}
