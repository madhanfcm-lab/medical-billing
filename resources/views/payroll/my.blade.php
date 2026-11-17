@extends('layouts.app')
@section('title', 'My payslips')
@section('subtitle', 'Only your own approved payslips are shown here.')
@section('breadcrumbs')<li class="breadcrumb-item active">My payslips</li>@endsection

@section('content')
<div class="card"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>Month</th><th class="text-end">Gross</th><th class="text-end">Deductions</th><th class="text-end">Net pay</th><th>Status</th><th class="text-end">Payslip</th></tr></thead>
        <tbody>
        @forelse ($entries as $e)
            <tr>
                <td class="fw-semibold">{{ $e->month_label }}</td>
                <td class="text-end">{{ money($e->total_earnings) }}</td><td class="text-end">{{ money($e->total_deductions) }}</td><td class="text-end fw-semibold">{{ money($e->net_pay) }}</td>
                <td>@include('payroll.partials.status', ['status' => $e->status])</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('payroll.payslips.show', $e) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="View and print"><i class="bi bi-printer"></i></a>
                    <a href="{{ route('payroll.payslips.pdf', $e) }}" class="btn btn-sm btn-outline-secondary" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">@include('partials.empty', ['icon' => 'bi-file-earmark-text', 'text' => 'No approved payslips for you yet. If you expected one, ask the admin to link your login to your employee record.'])</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
@endsection
