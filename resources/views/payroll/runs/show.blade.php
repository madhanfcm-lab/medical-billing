@extends('layouts.app')
@php use App\Enums\PayrollStatus as S; @endphp
@section('title', 'Payroll · '.$run->month_label)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('payroll.index') }}">{{ __('Payroll') }}</a></li>
    <li class="breadcrumb-item active">{{ __(':v1 · run #:v2', ['v1' => $run->month_label, 'v2' => $run->id]) }}</li>
@endsection
@section('actions')
    @if ($run->status === S::Draft)
        @can('payroll.manage')
            <button class="btn btn-primary js-action" data-url="{{ route('payroll.runs.review', $run) }}" data-method="POST" data-title="{{ __('Mark this payroll as reviewed?') }}" data-text="You can still reopen it until it is approved." data-confirm="Yes, reviewed"><i class="bi bi-check2-square me-1"></i>{{ __('Mark as reviewed') }}</button>
            <button class="btn btn-outline-danger payroll-reverse-btn" data-url="{{ route('payroll.runs.reverse', $run) }}" data-title="{{ __('Discard this draft payroll') }}" data-text="The entries are kept for history but no longer count, and the month can be generated again."><i class="bi bi-x-circle me-1"></i>{{ __('Discard draft') }}</button>
        @endcan
    @elseif ($run->status === S::Reviewed)
        @can('payroll.approve')
            <button class="btn btn-success js-action" data-url="{{ route('payroll.runs.approve', $run) }}" data-method="POST" data-title="{{ __('Approve this payroll?') }}" data-text="The figures are frozen: approved payroll cannot be edited, only paid or reversed. Approving does NOT mark anyone as paid." data-confirm="Yes, approve"><i class="bi bi-patch-check me-1"></i>{{ __('Approve') }}</button>
        @endcan
        @can('payroll.manage')
            <button class="btn btn-outline-secondary js-action" data-url="{{ route('payroll.runs.reopen', $run) }}" data-method="POST" data-title="{{ __('Reopen as a draft?') }}" data-text="Use this to correct the figures before approval." data-confirm="Yes, reopen"><i class="bi bi-unlock me-1"></i>{{ __('Reopen') }}</button>
            <button class="btn btn-outline-danger payroll-reverse-btn" data-url="{{ route('payroll.runs.reverse', $run) }}" data-title="{{ __('Discard this payroll') }}" data-text="The entries are kept for history but no longer count, and the month can be generated again."><i class="bi bi-x-circle me-1"></i>{{ __('Discard') }}</button>
        @endcan
    @elseif ($run->status === S::Approved)
        @can('payroll.approve')
            <button class="btn btn-outline-danger payroll-reverse-btn" data-url="{{ route('payroll.runs.reverse', $run) }}" data-title="{{ __('Reverse approved payroll') }}" data-text="Only possible while nothing in it is paid. The entries are kept for history and the month can be generated again."><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Reverse payroll') }}</button>
        @endcan
    @endif
@endsection

@section('content')
@include('payroll.partials.errors')
@php
    $steps = [S::Draft, S::Reviewed, S::Approved, S::Paid];
    $reached = array_search($run->status, $steps, true);
@endphp
<div class="card mb-3"><div class="card-body">
    <div class="row g-3 align-items-center">
        <div class="col-lg-5">
            <div class="d-flex align-items-center gap-2 mb-1"><span class="fs-5 fw-bold">{{ $run->month_label }}</span> @include('payroll.partials.status', ['status' => $run->status])</div>
            <div class="text-muted small">{{ __(':v1 · created :v2', ['v1' => $run->branch?->name, 'v2' => format_datetime($run->created_at)]) }}</div>
            @if ($run->reviewer)<div class="small text-muted">{{ __('Reviewed by :v1 on :v2', ['v1' => $run->reviewer->name, 'v2' => format_datetime($run->reviewed_at)]) }}</div>@endif
            @if ($run->approver)<div class="small text-muted">{{ __('Approved by :v1 on :v2', ['v1' => $run->approver->name, 'v2' => format_datetime($run->approved_at)]) }}</div>@endif
            @if ($run->status === S::Reversed)<div class="small text-danger mt-1"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Reversed on :v1: :v2', ['v1' => format_datetime($run->reversed_at), 'v2' => $run->reversal_reason]) }}</div>@endif
        </div>
        <div class="col-lg-7">
            <div class="row g-2 text-center">
                <div class="col-3"><div class="small text-muted">{{ __('Employees') }}</div><div class="fs-5 fw-bold">{{ $run->employee_count }}</div></div>
                <div class="col-3"><div class="small text-muted">{{ __('Gross') }}</div><div class="fs-5 fw-bold">{{ money($run->total_gross) }}</div></div>
                <div class="col-3"><div class="small text-muted">{{ __('Deductions') }}</div><div class="fs-5 fw-bold">{{ money($run->total_deductions) }}</div></div>
                <div class="col-3"><div class="small text-muted">{{ __('Net pay') }}</div><div class="fs-5 fw-bold text-primary">{{ money($run->total_net) }}</div></div>
            </div>
        </div>
    </div>
    @if ($run->status !== S::Reversed)
        <ol class="payroll-steps mt-3 mb-0">
            @foreach ($steps as $i => $step)
                <li class="{{ $reached !== false && $i <= $reached ? 'done' : '' }}">{{ $step->label() }}</li>
            @endforeach
        </ol>
    @endif
</div></div>

@if ($run->status === S::Draft || $run->status === S::Reviewed)
    <div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i>
        {{ $run->status === S::Draft ? __('This is a draft. Open an employee to refresh it from attendance or add a one-off bonus or deduction, then mark the payroll as reviewed.') : __('Reviewed. An approver can approve it now, or you can reopen it to make changes.') }}
        {{ __('No salary is marked as paid until someone records the payment after approval.') }}
    </div>
@elseif ($run->status === S::Approved)
    <div class="alert alert-info small"><i class="bi bi-lock me-1"></i>{!! __('Approved and frozen. Record each payment from the employee\'s row once the salary is actually paid.') !!}</div>
@endif

<div class="card"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>{{ __('Employee') }}</th><th class="text-center">{{ __('Payable days') }}</th><th class="text-end">{{ __('Gross') }}</th><th class="text-end">{{ __('Deductions') }}</th><th class="text-end">{{ __('Net pay') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
        <tbody>
        @forelse ($entries as $e)
            <tr class="{{ $e->status === S::Reversed ? 'table-light text-muted' : '' }}">
                <td><a href="{{ route('payroll.entries.show', $e) }}" class="fw-semibold">{{ $e->employee->name }}</a><div class="small text-muted">{{ $e->employee->employee_code }}</div></td>
                <td class="text-center">{{ $e->payable_days }} / {{ $e->period_days }}
                    @if ($e->unmarked_days > 0)<i class="bi bi-exclamation-triangle text-warning ms-1" title="{{ $e->unmarked_days }} day(s) have no attendance record"></i>@endif</td>
                <td class="text-end">{{ money($e->total_earnings) }}</td>
                <td class="text-end">{{ money($e->total_deductions) }}</td>
                <td class="text-end fw-semibold">{{ money($e->net_pay) }}</td>
                <td>@include('payroll.partials.status', ['status' => $e->status])
                    @if ($e->salary_payment_id)<div class="small text-muted">{{ format_date($e->salaryPayment?->payment_date) }}</div>@endif</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('payroll.entries.show', $e) }}" class="btn btn-sm btn-outline-primary" title="{{ __('Open') }}"><i class="bi bi-eye"></i></a>
                    @if ($e->status !== S::Reversed)<a href="{{ route('payroll.payslips.show', $e) }}" class="btn btn-sm btn-outline-secondary" target="_blank" title="{{ __('Payslip') }}"><i class="bi bi-file-earmark-text"></i></a>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7">@include('partials.empty', ['icon' => 'bi-people', 'text' => __('No entries.')])</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
@include('payroll.partials.reverse-modal')
@endsection
