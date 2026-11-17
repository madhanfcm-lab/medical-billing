<?php

namespace App\Reports;

use App\Enums\PayrollStatus;
use App\Models\Employee;
use App\Models\PayrollEntry;

class PayrollEmployeeReport extends PayrollReport
{
    public function key(): string
    {
        return 'payroll-employee';
    }

    public function title(): string
    {
        return 'Payroll: Employee-wise';
    }

    public function description(): string
    {
        return 'Gross pay, deductions and net pay per employee for the salary months in the period, with what has been paid and what is still to pay.';
    }

    public function icon(): string
    {
        return 'bi-person-lines-fill';
    }

    public function filters(): array
    {
        return ['period', 'employee', 'status'];
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $base = fn () => $this->entries($f);
        $paid = PayrollStatus::Paid->value;

        $t = $base()->selectRaw('COUNT(*) as n, COALESCE(SUM(total_earnings),0) as gross, COALESCE(SUM(total_deductions),0) as ded, COALESCE(SUM(net_pay),0) as net,
            COALESCE(SUM(CASE WHEN status = ? THEN net_pay ELSE 0 END),0) as paid', [$paid])->first();

        $per = $base()->selectRaw('employee_id, COUNT(*) as n, SUM(total_earnings) as gross, SUM(total_deductions) as ded, SUM(net_pay) as net,
            SUM(CASE WHEN status = ? THEN net_pay ELSE 0 END) as paid', [$paid])->groupBy('employee_id')->orderByDesc('net')->get();
        $emp = Employee::withTrashed()->whereIn('id', $per->pluck('employee_id'))->get(['id', 'name', 'employee_code'])->keyBy('id');

        [$rows, $rowTotal] = $this->limited($base()->with(['employee:id,name,employee_code,deleted_at', 'branch:id,name'])->orderBy('period_month')->orderBy('employee_id'), $limit);

        $unpaid = to_paise($t->net) - to_paise($t->paid);

        return $this->result($this->statusLabel($f), $f, [
            ReportResult::figure('Net pay', $t->net, 'money'),
            ReportResult::figure('Gross pay', $t->gross, 'money'),
            ReportResult::figure('Deductions', $t->ded, 'money'),
            ReportResult::figure('Paid', $t->paid, 'money'),
            ReportResult::figure('Not yet paid', from_paise($unpaid), 'money'),
            ReportResult::figure('Employees', $per->count()),
        ], [
            new ReportSection('By employee', [
                $this->col('code', 'Code'), $this->col('name', 'Employee'), $this->col('n', 'Months', 'int'), $this->col('gross', 'Gross', 'money'),
                $this->col('ded', 'Deductions', 'money'), $this->col('net', 'Net pay', 'money'), $this->col('paid', 'Paid', 'money'), $this->col('unpaid', 'Not yet paid', 'money'),
            ], $per->map(fn ($r) => [
                'code' => $emp[$r->employee_id]->employee_code, 'name' => $emp[$r->employee_id]->name, 'n' => $r->n, 'gross' => $r->gross, 'ded' => $r->ded,
                'net' => $r->net, 'paid' => $r->paid, 'unpaid' => from_paise(to_paise($r->net) - to_paise($r->paid)),
            ])->all(), ['code' => 'Total', 'n' => $t->n, 'gross' => $t->gross, 'ded' => $t->ded, 'net' => $t->net, 'paid' => $t->paid, 'unpaid' => from_paise($unpaid)]),
            new ReportSection('Payroll entries', [
                $this->col('month', 'Salary month'), $this->col('code', 'Code'), $this->col('name', 'Employee'), $this->col('branch', 'Branch'), $this->col('days', 'Payable days'),
                $this->col('gross', 'Gross', 'money'), $this->col('ded', 'Deductions', 'money'), $this->col('net', 'Net pay', 'money'), $this->col('status', 'Status'), $this->col('paid_on', 'Paid on', 'date'),
            ], $rows->map(fn (PayrollEntry $e) => [
                'month' => $e->month_label, 'code' => $e->employee->employee_code, 'name' => $e->employee->name, 'branch' => $e->branch?->name,
                'days' => $e->payable_days.' / '.$e->period_days, 'gross' => $e->total_earnings, 'ded' => $e->total_deductions, 'net' => $e->net_pay,
                'status' => $e->status->label(), 'paid_on' => $e->paid_at?->toDateString(),
            ])->all(), ['month' => 'Total', 'gross' => $t->gross, 'ded' => $t->ded, 'net' => $t->net], $rowTotal),
        ]);
    }
}
