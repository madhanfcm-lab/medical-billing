@extends('layouts.app')
@section('title', __('Profit & Loss'))
@section('subtitle', $period->label())
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">{{ __('Expenses') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Profit & Loss') }}</li>
@endsection

@section('content')
@php
    $cash = $statement['cash']; $acc = $statement['accrual']; $memo = $statement['memo']; $inv = $statement['inventory'];
    $branches = $branchSwitcher['branches'] ?? collect();
    $isCustom = $period->preset === 'custom';
    $m = fn (int $p) => money(from_paise($p));
    $tone = fn (int $p) => $p < 0 ? 'text-danger' : 'text-success';
@endphp

<form method="GET" action="{{ route('expenses.pnl') }}" class="card mb-3" novalidate>
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-3 col-xl-2"><label for="pPreset" class="form-label small mb-1">{{ __('Period') }}</label>
            <select name="preset" id="pPreset" class="form-select form-select-sm">@foreach ($presets as $v => $l)<option value="{{ $v }}" @selected($period->preset === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2 pnl-custom {{ $isCustom ? '' : 'd-none' }}"><label for="pFrom" class="form-label small mb-1">{{ __('From') }}</label>
            <input type="date" id="pFrom" name="from" value="{{ $isCustom ? $period->from->toDateString() : '' }}" class="form-control form-control-sm @error('from') is-invalid @enderror"><div class="invalid-feedback">{{ $errors->first('from') }}</div></div>
        <div class="col-6 col-md-2 pnl-custom {{ $isCustom ? '' : 'd-none' }}"><label for="pTo" class="form-label small mb-1">{{ __('To') }}</label>
            <input type="date" id="pTo" name="to" value="{{ $isCustom ? $period->to->toDateString() : '' }}" class="form-control form-control-sm @error('to') is-invalid @enderror"><div class="invalid-feedback">{{ $errors->first('to') }}</div></div>
        @if ($branches->count() > 1)
            <div class="col-6 col-md-3 col-xl-2"><label for="pBranch" class="form-label small mb-1">{{ __('Branch') }}</label>
                <select name="branch" id="pBranch" class="form-select form-select-sm"><option value="all" @selected($branchChoice === 'all')>{{ __('All branches') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchChoice === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-6 col-md-2"><label for="pGroup" class="form-label small mb-1">{{ __('Trend by') }}</label>
            <select name="group" id="pGroup" class="form-select form-select-sm">@foreach (['day' => 'Day', 'month' => 'Month', 'year' => 'Year'] as $v => $l)<option value="{{ $v }}" @selected($group === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-auto"><button class="btn btn-sm btn-primary px-3">{{ __('Apply') }}</button> <a href="{{ route('expenses.pnl') }}" class="btn btn-sm btn-light">{{ __('Reset') }}</a></div>
    </div>
</form>

<div class="alert alert-info small">
    <strong>{{ __('How to read this page.') }}</strong> {{ __('Money received, money billed and money owed are different things and are never added together.') }}
    <ul class="mb-0 mt-1">
        <li><strong>{{ __('Cash basis (the headline)') }}</strong>{!! __(': revenue = payments actually received, by payment date (the same "collected" figure as the Financial analytics dashboard; it includes receipts on invoices cancelled later, because the money was received). Expenses =') !!} <em>{{ __('approved') }}</em> {{ __('expenses, by expense date.') }}</li>
        <li><strong>{{ __('Accrual view') }}</strong>{{ __(': revenue = value of non-cancelled invoices, by invoice date, whether or not it has been paid yet. Same approved expenses.') }}</li>
        <li><strong>{{ __('Inventory cost') }}</strong>{{ __(' (accrual view only): the value of stock actually used up, written off, counted short or returned at a different price, taken from the stock history. It is a cost of the period, not a payment, so it never changes the cash basis. Buying stock is not a cost: it is an asset until the stock is used (see the stock lines on the right).') }}</li>
        <li>{{ __('Not counted as expenses: draft, submitted and rejected entries, and salary payments recorded in the Salary module (shown separately below). Outstanding receivables are shown for information only.') }}</li>
    </ul>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><div class="stat-label">{{ __('Total revenue (cash received)') }}</div><div class="stat-value">{{ $m($cash['revenue']) }}</div>
        <div class="small text-muted">{{ __('Invoice payments :v1 + EMI payments :v2', ['v1' => $m($cash['invoice_receipts']), 'v2' => $m($cash['emi_receipts'])]) }}</div></div></div></div>
    <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><div class="stat-label">{{ __('Total expenses (approved)') }}</div><div class="stat-value">{{ $m($cash['expenses']) }}</div>
        <div class="small text-muted">{{ __(':v1 approved entries', ['v1' => $memo['expense_count']]) }}</div></div></div></div>
    <div class="col-md-4"><div class="card stat-card h-100"><div class="card-body"><div class="stat-label">{{ __('Net operating result (cash basis)') }}</div><div class="stat-value {{ $tone($cash['net']) }}">{{ $m($cash['net']) }}</div>
        <div class="small text-muted">{{ __('Revenue received minus approved expenses') }}</div></div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card h-100">
        <div class="card-header">{{ __('Profit & loss statement · :v1', ['v1' => $period->label()]) }}</div>
        <div class="table-responsive"><table class="table mb-0 align-middle">
            <thead class="table-light"><tr><th></th><th class="text-end">{{ __('Cash basis') }}</th><th class="text-end">{{ __('Accrual (billed)') }}</th></tr></thead>
            <tbody>
                <tr><td>{{ __('Revenue') }}<div class="small text-muted">{{ __('cash = received · accrual = billed') }}</div></td><td class="text-end">{{ $m($cash['revenue']) }}</td><td class="text-end">{{ $m($acc['revenue']) }}</td></tr>
                <tr><td>{{ __('Less: approved expenses') }}</td><td class="text-end">{{ $m($cash['expenses']) }}</td><td class="text-end">{{ $m($acc['expenses']) }}</td></tr>
                <tr><td>{{ __('Less: Inventory cost') }}<div class="small text-muted">{{ __('stock used, not a payment: not in the cash basis') }}</div></td><td class="text-end text-muted">—</td><td class="text-end">{{ $m($inv['total']) }}</td></tr>
                <tr class="small text-muted"><td class="ps-4">{{ __('Inventory consumed (net of reversals)') }}</td><td></td><td class="text-end">{{ $m($inv['consumed']) }}</td></tr>
                <tr class="small text-muted"><td class="ps-4">{{ __('Write-offs (damaged, expired, removed)') }}</td><td></td><td class="text-end">{{ $m($inv['write_offs']) }}</td></tr>
                <tr class="small text-muted"><td class="ps-4">{{ __('Count differences (short less over)') }}</td><td></td><td class="text-end">{{ $m($inv['count_differences']) }}</td></tr>
                <tr class="small text-muted"><td class="ps-4">{{ __('Purchase return price difference (gain lowers the cost)') }}</td><td></td><td class="text-end">{{ $m(-$inv['return_difference']) }}</td></tr>
                <tr class="fw-semibold"><td>{{ __('Net operating result') }}</td><td class="text-end {{ $tone($cash['net']) }}">{{ $m($cash['net']) }}</td><td class="text-end {{ $tone($acc['net']) }}">{{ $m($acc['net']) }}</td></tr>
            </tbody>
        </table></div>
    </div></div>
    <div class="col-lg-6"><div class="card h-100">
        <div class="card-header">{{ __('Not part of the result above (for information)') }}</div>
        <div class="table-responsive"><table class="table mb-0 align-middle">
            <tbody>
                <tr><td>{{ __('Outstanding receivables today') }}<div class="small text-muted">{{ __('Owed by patients now (snapshot, not period based). Not revenue received and not netted.') }}</div></td><td class="text-end">{{ $m($memo['outstanding']) }}</td></tr>
                <tr><td>{{ __('Stock purchased in the period (value received)') }}<div class="small text-muted">{{ __('An asset, not a cost. Supplier payments are not tracked in the app, so they are outside the cash column.') }}</div></td><td class="text-end">{{ $m($memo['stock_purchased']) }}</td></tr>
                <tr><td>{{ __('Stock value at the start of the period') }}</td><td class="text-end">{{ $m($memo['stock_opening']) }}</td></tr>
                <tr><td>{{ __('Stock value at the end of the period') }}<div class="small text-muted">{{ __('Moving average cost, from the stock history') }}</div></td><td class="text-end">{{ $m($memo['stock_closing']) }}</td></tr>
                <tr><td>{{ __('Purchase returns (supplier credit value)') }}</td><td class="text-end">{{ $m($memo['purchase_returns_credit']) }}</td></tr>
                <tr><td>{{ __('Salary payments in the period') }}<div class="small text-muted">{{ __('From the Salary module; not in expenses. Do not also enter salary as an expense.') }}</div></td><td class="text-end">{{ $m($memo['salary_paid']) }}</td></tr>
                <tr><td>{{ __('Cash result after salary payments') }}</td><td class="text-end {{ $tone($memo['cash_net_after_salary']) }}">{{ $m($memo['cash_net_after_salary']) }}</td></tr>
                @foreach (['draft' => 'Draft expenses', 'submitted' => 'Submitted, awaiting approval', 'rejected' => 'Rejected expenses'] as $k => $l)
                    <tr><td>{{ $l }}<div class="small text-muted">{{ __('Excluded from expenses until approved') }}</div></td><td class="text-end">{{ $m($memo['pending'][$k]['paise']) }} <span class="text-muted small">({{ $memo['pending'][$k]['n'] }})</span></td></tr>
                @endforeach
            </tbody>
        </table></div>
    </div></div>
</div>

<div class="card mb-4">
    <div class="card-header">{{ __('Cash collected vs approved expenses, by :v1', ['v1' => $group]) }} <span class="text-muted small">{{ __('· cash basis') }}</span></div>
    <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
        <thead><tr><th>{{ ucfirst($group) }}</th><th class="text-end">{{ __('Collected') }}</th><th class="text-end">{{ __('Expenses') }}</th><th class="text-end">{{ __('Net') }}</th></tr></thead>
        <tbody>
        @forelse ($trend as $r)
            <tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $m($r['collected']) }}</td><td class="text-end">{{ $m($r['expenses']) }}</td><td class="text-end {{ $tone($r['net']) }}">{{ $m($r['net']) }}</td></tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No collections or approved expenses in this period.') }}</td></tr>
        @endforelse
        </tbody>
        @if ($trend)<tfoot class="fw-semibold"><tr><td>{{ __('Total') }}</td><td class="text-end">{{ $m($cash['revenue']) }}</td><td class="text-end">{{ $m($cash['expenses']) }}</td><td class="text-end {{ $tone($cash['net']) }}">{{ $m($cash['net']) }}</td></tr></tfoot>@endif
    </table></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header">{{ __('Approved expenses by category') }}</div>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <tbody>@forelse ($categories as $c)<tr><td>{{ $c['name'] }}</td><td class="text-end text-muted">{{ $c['n'] }}</td><td class="text-end">{{ $m($c['paise']) }}</td></tr>@empty<tr><td class="text-center text-muted py-4">{{ __('No approved expenses.') }}</td></tr>@endforelse</tbody>
        </table></div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header">{{ __('Approved expenses by branch') }}</div>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <tbody>@forelse ($branchRows as $c)<tr><td>{{ $c['name'] }}</td><td class="text-end text-muted">{{ $c['n'] }}</td><td class="text-end">{{ $m($c['paise']) }}</td></tr>@empty<tr><td class="text-center text-muted py-4">{{ __('No approved expenses.') }}</td></tr>@endforelse</tbody>
        </table></div></div></div>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
    @php $rq = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()]; @endphp
    @can('reports.view')
        <a href="{{ route('reports.show', ['report' => 'profit-loss'] + $rq) }}" class="btn btn-sm btn-outline-secondary">{{ __('P&L report (Excel / PDF)') }}</a>
        <a href="{{ route('reports.show', ['report' => 'expense-vs-collection'] + $rq) }}" class="btn btn-sm btn-outline-secondary">{{ __('Expense vs collection') }}</a>
    @endcan
    @can('reports.view')<a href="{{ route('analytics.financial') }}" class="btn btn-sm btn-outline-secondary">{{ __('Financial analytics') }}</a>@endcan
</div>
@endsection

@push('scripts')
<script>
$('#pPreset').on('change', function () { $('.pnl-custom').toggleClass('d-none', this.value !== 'custom'); });
</script>
@endpush
