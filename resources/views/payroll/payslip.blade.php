@php
    use App\Enums\PayrollStatus as S;
    use App\Enums\PayrollComponentKind as K;
    $earnings = $entry->lines->where('kind', K::Earning)->values();
    $deductions = $entry->lines->where('kind', K::Deduction)->values();
    $rows = max($earnings->count() + 1, $deductions->count());
    $final = in_array($entry->status, [S::Approved, S::Paid], true);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Payslip :v1 :v2', ['v1' => $entry->employee->employee_code, 'v2' => $entry->period_month->translatedFormat('M Y')]) }}</title>
    @include('partials.doc-style')
</head>
<body>
@unless ($pdf)
    <div class="toolbar"><button onclick="window.print()">{{ __('Print') }}</button> <a href="{{ route('payroll.payslips.pdf', $entry) }}">{{ __('Download PDF') }}</a></div>
@endunless
<div class="sheet">
    @include('partials.doc-header', ['branch' => $entry->branch, 'docTitle' => 'PAYSLIP', 'docMeta' => $entry->month_label])

    @unless ($final)
        <div style="text-align:center; margin-bottom:8px"><span class="stamp {{ $entry->status === S::Reversed ? 'due' : '' }}">{{ $entry->status === S::Reversed ? __('REVERSED') : __('DRAFT: NOT APPROVED') }}</span></div>
    @endunless

    <table class="items" style="margin-bottom:10px">
        <tbody>
            <tr><td class="muted" style="width:20%">{{ __('Employee') }}</td><td style="width:30%"><strong>{{ $entry->employee->name }}</strong></td><td class="muted" style="width:20%">{{ __('Employee code') }}</td><td>{{ $entry->employee->employee_code }}</td></tr>
            <tr><td class="muted">{{ __('Designation') }}</td><td>{{ $entry->employee->designation ?? '—' }}</td><td class="muted">{{ __('Date of joining') }}</td><td>{{ format_date($entry->employee->joining_date) }}</td></tr>
            <tr><td class="muted">{{ __('Salary month') }}</td><td>{{ $entry->month_label }}</td><td class="muted">{{ __('Payable days') }}</td><td>{{ $entry->payable_days }} of {{ $entry->period_days }}</td></tr>
            <tr><td class="muted">{{ __('Attendance') }}</td><td colspan="3">{{ __('Present :v1 · Half day :v2 · Leave :v3 · Absent :v4', ['v1' => $entry->present_days, 'v2' => $entry->half_days, 'v3' => $entry->leave_days, 'v4' => $entry->absent_days]) }}@if ($entry->unmarked_days) {{ __('· Not marked :v1', ['v1' => $entry->unmarked_days]) }}@endif</td></tr>
        </tbody>
    </table>

    <table class="items">
        <thead><tr><th style="width:30%">{{ __('Earnings') }}</th><th class="r" style="width:20%">{{ __('Amount') }}</th><th style="width:30%">{{ __('Deductions') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead>
        <tbody>
            @for ($i = 0; $i < $rows; $i++)
                @php
                    $e = $i === 0 ? null : ($earnings[$i - 1] ?? null);
                    $d = $deductions[$i] ?? null;
                @endphp
                <tr>
                    @if ($i === 0)
                        <td>{{ __('Basic salary') }} <span class="muted">({{ money($entry->basic_salary) }} × {{ $entry->payable_days }}/{{ $entry->period_days }})</span></td><td class="r">{{ money($entry->earned_basic) }}</td>
                    @else
                        <td>{{ $e?->name }}</td><td class="r">{{ $e ? money($e->amount) : '' }}</td>
                    @endif
                    <td>{{ $d?->name }}</td><td class="r">{{ $d ? money($d->amount) : '' }}</td>
                </tr>
            @endfor
            <tr style="font-weight:bold"><td>{{ __('Gross earnings') }}</td><td class="r">{{ money($entry->total_earnings) }}</td><td>{{ __('Total deductions') }}</td><td class="r">{{ money($entry->total_deductions) }}</td></tr>
        </tbody>
    </table>

    <table class="totals" style="margin-top:8px"><tr class="grand"><td>{{ __('Net pay') }}</td><td class="r">{{ money($entry->net_pay) }}</td></tr></table>
    <div class="muted" style="margin-top:4px">{{ \App\Support\AmountInWords::rupees(max(0, (float) $entry->net_pay)) }}</div>

    @if ($entry->salaryPayment)
        <div class="box" style="margin-top:10px">{{ __('Paid on :v1 by :v2', ['v1' => format_date($entry->salaryPayment->payment_date), 'v2' => $entry->salaryPayment->mode->label()]) }}@if ($entry->salaryPayment->reference_no) {{ __('(Ref: :v1)', ['v1' => $entry->salaryPayment->reference_no]) }}@endif.</div>
    @elseif ($final)
        <div class="box muted" style="margin-top:10px">{{ __('Payment status: not recorded as paid yet.') }}</div>
    @endif

    <div class="foot">{{ __('This is a computer generated payslip. :v1', ['v1' => setting('invoice_footer')]) }}</div>
</div>
</body>
</html>
