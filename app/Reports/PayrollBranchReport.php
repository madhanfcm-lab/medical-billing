<?php

namespace App\Reports;

use App\Enums\PayrollStatus;
use App\Models\Branch;
use Illuminate\Support\Carbon;

class PayrollBranchReport extends PayrollReport
{
    public function key(): string
    {
        return 'payroll-branch';
    }

    public function title(): string
    {
        return 'Payroll: Branch-wise';
    }

    public function description(): string
    {
        return 'Salary cost per branch and per month: gross, deductions, net pay, paid and still to pay.';
    }

    public function icon(): string
    {
        return 'bi-buildings';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $base = fn () => $this->entries($f);
        $paid = PayrollStatus::Paid->value;
        $sums = 'COUNT(*) as n, COUNT(DISTINCT employee_id) as people, SUM(total_earnings) as gross, SUM(total_deductions) as ded, SUM(net_pay) as net,
            SUM(CASE WHEN status = ? THEN net_pay ELSE 0 END) as paid';

        $byBranch = $base()->selectRaw("branch_id, $sums", [$paid])->groupBy('branch_id')->orderByDesc('net')->get();
        $branches = Branch::query()->whereIn('id', $byBranch->pluck('branch_id'))->pluck('name', 'id');
        $byMonth = $base()->selectRaw("branch_id, period_month, $sums", [$paid])->groupBy('branch_id', 'period_month')->orderBy('period_month')->orderBy('branch_id')->get();

        $totals = ['n' => 0, 'gross' => 0, 'ded' => 0, 'net' => 0, 'paid' => 0];
        foreach ($byBranch as $r) {
            $totals['n'] += $r->n;
            foreach (['gross', 'ded', 'net', 'paid'] as $k) {
                $totals[$k] += to_paise($r->$k);
            }
        }
        $money = fn (int $p) => from_paise($p);

        $columns = fn (bool $month) => array_values(array_filter([
            $this->col('branch', 'Branch'), $month ? $this->col('month', 'Salary month') : null, $this->col('people', 'Employees', 'int'), $this->col('n', 'Payslips', 'int'),
            $this->col('gross', 'Gross', 'money'), $this->col('ded', 'Deductions', 'money'), $this->col('net', 'Net pay', 'money'), $this->col('paid', 'Paid', 'money'), $this->col('unpaid', 'Not yet paid', 'money'),
        ]));
        $row = fn ($r, ?string $month = null) => array_filter([
            'branch' => $branches[$r->branch_id] ?? '—', 'month' => $month, 'people' => $r->people, 'n' => $r->n, 'gross' => $r->gross, 'ded' => $r->ded,
            'net' => $r->net, 'paid' => $r->paid, 'unpaid' => $money(to_paise($r->net) - to_paise($r->paid)),
        ], fn ($v, $k) => $k !== 'month' || $v !== null, ARRAY_FILTER_USE_BOTH);

        return $this->result($this->statusLabel($f), $f, [
            ReportResult::figure('Net pay', $money($totals['net']), 'money'),
            ReportResult::figure('Gross pay', $money($totals['gross']), 'money'),
            ReportResult::figure('Paid', $money($totals['paid']), 'money'),
            ReportResult::figure('Not yet paid', $money($totals['net'] - $totals['paid']), 'money'),
            ReportResult::figure('Branches', $byBranch->count()),
        ], [
            new ReportSection('By branch', $columns(false), $byBranch->map(fn ($r) => $row($r))->all(),
                ['branch' => 'Total', 'n' => $totals['n'], 'gross' => $money($totals['gross']), 'ded' => $money($totals['ded']), 'net' => $money($totals['net']), 'paid' => $money($totals['paid']), 'unpaid' => $money($totals['net'] - $totals['paid'])]),
            new ReportSection('By branch and month', $columns(true), $byMonth->map(fn ($r) => $row($r, Carbon::parse($r->period_month)->format('M Y')))->all()),
        ]);
    }
}
