@extends('layouts.app')
@section('title', 'Profit & Loss')
@section('subtitle', $period->label())
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">Expenses</a></li>
    <li class="breadcrumb-item active">Profit &amp; Loss</li>
@endsection

@section('content')
@php
    $cash = $statement['cash']; $acc = $statement['accrual']; $memo = $statement['memo'];
    $branches = $branchSwitcher['branches'] ?? collect();
    $isCustom = $period->preset === 'custom';
    $m = fn (int $p) => money(from_paise($p));
    $tone = fn (int $p) => $p < 0 ? 'text-danger' : 'text-success';
@endphp

<form method="GET" action="{{ route('expenses.pnl') }}" class="card mb-3" novalidate>
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-3 col-xl-2"><label for="pPreset" class="form-label small mb-1">Period</label>
            <select name="preset" id="pPreset" class="form-select form-select-sm">@foreach ($presets as $v => $l)<option value="{{ $v }}" @selected($period->preset === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2 pnl-custom {{ $isCustom ? '' : 'd-none' }}"><label for="pFrom" class="form-label small mb-1">From</label>
            <input type="date" id="pFrom" name="from" value="{{ $isCustom ? $period->from->toDateString() : '' }}" class="form-control form-control-sm @error('from') is-invalid @enderror"><div class="invalid-feedback">{{ $errors->first('from') }}</div></div>
        <div class="col-6 col-md-2 pnl-custom {{ $isCustom ? '' : 'd-none' }}"><label for="pTo" class="form-label small mb-1">To</label>
            <input type="date" id="pTo" name="to" value="{{ $isCustom ? $period->to->toDateString() : '' }}" class="form-control form-control-sm @error('to') is-invalid @enderror"><div class="invalid-feedback">{{ $errors->first('to') }}</div></div>
        @if ($branches->count() > 1)
            <div class="col-6 col-md-3 col-xl-2"><label for="pBranch" class="form-label small mb-1">Branch</label>
                <select name="branch" id="pBranch" class="form-select form-select-sm"><option value="all" @selected($branchChoice === 'all')>All branches</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchChoice === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-6 col-md-2"><label for="pGroup" class="form-label small mb-1">Trend by</label>
            <select name="group" id="pGroup" class="form-select form-select-sm">@foreach (['day' => 'Day', 'month' => 'Month', 'year' => 'Year'] as $v => $l)<option value="{{ $v }}" @selected($group === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-auto"><button class="btn btn-sm btn-primary px-3">Apply</button> <a href="{{ route('expenses.pnl') }}" class="btn btn-sm btn-light">Reset</a></div>
    </div>
</form>

<div class="alert alert-info small">
    <strong>How to read this page.</strong> Money received, money billed and money owed are different things and are never added together.
    <ul class="mb-0 mt-1">
        <li><strong>Cash basis (the headline)</strong>: revenue = payments actually received, by payment date (the same "collected" figure as the Financial analytics dashboard; it includes receipts on invoices cancelled later, because the money was received). Expenses = <em>approved</em> expenses, by expense date.</li>
        <li><strong>Accrual view</strong>: revenue = value of non-cancelled invoices, by invoice date, whether or not it has been paid yet. Same approved expenses.</li>
        <li>Not counted as expenses: draft, submitted and rejected entries, and salary payments recorded in the Salary module (shown separately below). Outstanding receivables are shown for information only.</li>
    </ul>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><div class="stat-label">Total revenue (cash received)</div><div class="stat-value">{{ $m($cash['revenue']) }}</div>
        <div class="small text-muted">Invoice payments {{ $m($cash['invoice_receipts']) }} + EMI payments {{ $m($cash['emi_receipts']) }}</div></div></div></div>
    <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><div class="stat-label">Total expenses (approved)</div><div class="stat-value">{{ $m($cash['expenses']) }}</div>
        <div class="small text-muted">{{ $memo['expense_count'] }} approved entries</div></div></div></div>
    <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><div class="stat-label">Net operating result (cash basis)</div><div class="stat-value {{ $tone($cash['net']) }}">{{ $m($cash['net']) }}</div>
        <div class="small text-muted">Revenue received minus approved expenses</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card h-100">
        <div class="card-header">Profit &amp; loss statement · {{ $period->label() }}</div>
        <div class="table-responsive"><table class="table mb-0 align-middle">
            <thead class="table-light"><tr><th></th><th class="text-end">Cash basis</th><th class="text-end">Accrual (billed)</th></tr></thead>
            <tbody>
                <tr><td>Revenue<div class="small text-muted">cash = received · accrual = billed</div></td><td class="text-end">{{ $m($cash['revenue']) }}</td><td class="text-end">{{ $m($acc['revenue']) }}</td></tr>
                <tr><td>Less: approved expenses</td><td class="text-end">{{ $m($cash['expenses']) }}</td><td class="text-end">{{ $m($acc['expenses']) }}</td></tr>
                <tr class="fw-semibold"><td>Net operating result</td><td class="text-end {{ $tone($cash['net']) }}">{{ $m($cash['net']) }}</td><td class="text-end {{ $tone($acc['net']) }}">{{ $m($acc['net']) }}</td></tr>
            </tbody>
        </table></div>
    </div></div>
    <div class="col-lg-6"><div class="card h-100">
        <div class="card-header">Not part of the result above (for information)</div>
        <div class="table-responsive"><table class="table mb-0 align-middle">
            <tbody>
                <tr><td>Outstanding receivables today<div class="small text-muted">Owed by patients now (snapshot, not period based). Not revenue received and not netted.</div></td><td class="text-end">{{ $m($memo['outstanding']) }}</td></tr>
                <tr><td>Salary payments in the period<div class="small text-muted">From the Salary module; not in expenses. Do not also enter salary as an expense.</div></td><td class="text-end">{{ $m($memo['salary_paid']) }}</td></tr>
                <tr><td>Cash result after salary payments</td><td class="text-end {{ $tone($memo['cash_net_after_salary']) }}">{{ $m($memo['cash_net_after_salary']) }}</td></tr>
                @foreach (['draft' => 'Draft expenses', 'submitted' => 'Submitted, awaiting approval', 'rejected' => 'Rejected expenses'] as $k => $l)
                    <tr><td>{{ $l }}<div class="small text-muted">Excluded from expenses until approved</div></td><td class="text-end">{{ $m($memo['pending'][$k]['paise']) }} <span class="text-muted small">({{ $memo['pending'][$k]['n'] }})</span></td></tr>
                @endforeach
            </tbody>
        </table></div>
    </div></div>
</div>

<div class="card mb-4">
    <div class="card-header">Cash collected vs approved expenses, by {{ $group }} <span class="text-muted small">· cash basis</span></div>
    <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
        <thead><tr><th>{{ ucfirst($group) }}</th><th class="text-end">Collected</th><th class="text-end">Expenses</th><th class="text-end">Net</th></tr></thead>
        <tbody>
        @forelse ($trend as $r)
            <tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $m($r['collected']) }}</td><td class="text-end">{{ $m($r['expenses']) }}</td><td class="text-end {{ $tone($r['net']) }}">{{ $m($r['net']) }}</td></tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">No collections or approved expenses in this period.</td></tr>
        @endforelse
        </tbody>
        @if ($trend)<tfoot class="fw-semibold"><tr><td>Total</td><td class="text-end">{{ $m($cash['revenue']) }}</td><td class="text-end">{{ $m($cash['expenses']) }}</td><td class="text-end {{ $tone($cash['net']) }}">{{ $m($cash['net']) }}</td></tr></tfoot>@endif
    </table></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header">Approved expenses by category</div>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <tbody>@forelse ($categories as $c)<tr><td>{{ $c['name'] }}</td><td class="text-end text-muted">{{ $c['n'] }}</td><td class="text-end">{{ $m($c['paise']) }}</td></tr>@empty<tr><td class="text-center text-muted py-4">No approved expenses.</td></tr>@endforelse</tbody>
        </table></div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header">Approved expenses by branch</div>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <tbody>@forelse ($branchRows as $c)<tr><td>{{ $c['name'] }}</td><td class="text-end text-muted">{{ $c['n'] }}</td><td class="text-end">{{ $m($c['paise']) }}</td></tr>@empty<tr><td class="text-center text-muted py-4">No approved expenses.</td></tr>@endforelse</tbody>
        </table></div></div></div>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
    @php $rq = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()]; @endphp
    @can('reports.view')
        <a href="{{ route('reports.show', ['report' => 'profit-loss'] + $rq) }}" class="btn btn-sm btn-outline-secondary">P&amp;L report (Excel / PDF)</a>
        <a href="{{ route('reports.show', ['report' => 'expense-vs-collection'] + $rq) }}" class="btn btn-sm btn-outline-secondary">Expense vs collection</a>
    @endcan
    @can('reports.view')<a href="{{ route('analytics.financial') }}" class="btn btn-sm btn-outline-secondary">Financial analytics</a>@endcan
</div>
@endsection

@push('scripts')
<script>
$('#pPreset').on('change', function () { $('.pnl-custom').toggleClass('d-none', this.value !== 'custom'); });
</script>
@endpush
