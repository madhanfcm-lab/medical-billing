<?php

namespace App\Reports;

use App\Enums\PayrollStatus;
use App\Models\PayrollEntry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared base of the payroll reports. They need payroll.view on top of reports.view (the report screens, Excel and PDF
 * all check it), so the sensitive pay figures stay behind the payroll permission.
 */
abstract class PayrollReport extends AbstractReport
{
    public function permission(): string
    {
        return 'payroll.view';
    }

    public function filters(): array
    {
        return ['period', 'status'];
    }

    public function statusOptions(): array
    {
        return collect(PayrollStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all() + ['all' => 'Every status (including draft and reversed)'];
    }

    /** Payroll entries of the chosen salary months. Without a status filter only approved and paid payroll counts. */
    protected function entries(ReportFilters $f): Builder
    {
        return PayrollEntry::query()
            ->when($f->from, fn ($q) => $q->whereDate('period_month', '>=', $f->from->copy()->startOfMonth()->toDateString()))
            ->when($f->to, fn ($q) => $q->whereDate('period_month', '<=', $f->to->toDateString()))
            ->when($f->employeeId, fn ($q) => $q->where('employee_id', $f->employeeId))
            ->when(
                $f->status === 'all',
                fn ($q) => $q,
                fn ($q) => $f->status && PayrollStatus::tryFrom($f->status)
                    ? $q->where('status', $f->status)
                    : $q->whereIn('status', [PayrollStatus::Approved->value, PayrollStatus::Paid->value]),
            );
    }

    protected function statusLabel(ReportFilters $f): string
    {
        return match (true) {
            $f->status === 'all' => 'Every status',
            (bool) ($f->status && PayrollStatus::tryFrom($f->status)) => 'Status: '.PayrollStatus::from($f->status)->label(),
            default => 'Approved and paid payroll',
        };
    }
}
