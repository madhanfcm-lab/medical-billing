@extends('layouts.app')
@section('title', __('Financial analytics'))
@section('subtitle', $data['period']['label'].($data['doctor_id'] ? ' · one doctor' : ''))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('reports.index') }}">{{ __('Reports') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Financial analytics') }}</li>
@endsection

@section('content')
@php
    $period = $data['period'];
    $reportQuery = ['from' => $period['from'], 'to' => $period['to']] + ($data['doctor_id'] ? ['doctor_id' => $data['doctor_id']] : []);
    $branches = $branchSwitcher['branches'] ?? collect();
    $isCustom = $period['preset'] === 'custom';
@endphp

<form method="GET" action="{{ route('analytics.financial') }}" class="card mb-3 analytics-filters" id="analyticsFilters" novalidate>
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-3 col-xl-2">
            <label for="analyticsPreset" class="form-label small mb-1">{{ __('Period') }}</label>
            <select name="preset" id="analyticsPreset" class="form-select form-select-sm">
                @foreach ($presets as $value => $label)<option value="{{ $value }}" @selected($period['preset'] === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="col-6 col-md-2 analytics-custom {{ $isCustom ? '' : 'd-none' }}">
            <label for="analyticsFrom" class="form-label small mb-1">{{ __('From') }}</label>
            <input type="date" id="analyticsFrom" name="from" value="{{ $isCustom ? $period['from'] : '' }}" class="form-control form-control-sm @error('from') is-invalid @enderror">
            <div class="invalid-feedback">{{ $errors->first('from') }}</div>
        </div>
        <div class="col-6 col-md-2 analytics-custom {{ $isCustom ? '' : 'd-none' }}">
            <label for="analyticsTo" class="form-label small mb-1">{{ __('To') }}</label>
            <input type="date" id="analyticsTo" name="to" value="{{ $isCustom ? $period['to'] : '' }}" class="form-control form-control-sm @error('to') is-invalid @enderror">
            <div class="invalid-feedback">{{ $errors->first('to') }}</div>
        </div>
        @if ($branches->count() > 1)
            <div class="col-6 col-md-3 col-xl-2">
                <label for="analyticsBranch" class="form-label small mb-1">{{ __('Branch') }}</label>
                <select name="branch" id="analyticsBranch" class="form-select form-select-sm">
                    <option value="all" @selected($branchChoice === 'all')>{{ __('All branches') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchChoice === (string) $b->id)>{{ $b->name }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="col-6 col-md-3 col-xl-2">
            <label for="analyticsDoctor" class="form-label small mb-1">{{ __('Doctor') }}</label>
            <select name="doctor_id" id="analyticsDoctor" class="form-select form-select-sm @error('doctor_id') is-invalid @enderror">
                <option value="">{{ __('All doctors') }}</option>
                @foreach ($doctors as $d)<option value="{{ $d->id }}" @selected($data['doctor_id'] === $d->id)>{{ $d->name }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('doctor_id') }}</div>
        </div>
        <div class="col-auto"><button class="btn btn-sm btn-primary px-3">{{ __('Apply') }}</button> <a href="{{ route('analytics.financial') }}" class="btn btn-sm btn-light">{{ __('Reset') }}</a></div>
    </div>
</form>

@if ($data['doctor_id'])
    <div class="alert alert-info py-2 small"><i class="bi bi-info-circle me-1"></i>{!! __('A doctor filter shows that doctor\'s invoices and the payments made against them. Stand-alone EMI plans have no doctor, so they are left out.') !!}</div>
@endif

{{-- Collection windows: independent of the period above --}}
<h2 class="analytics-heading">{{ __('Collections') }} <span class="text-muted fw-normal small">{{ __('· money received, whatever period is chosen') }}</span></h2>
<div class="row g-3 mb-4">
    @foreach ($data['snapshot'] as $c)
        <div class="col-6 col-md-4 col-xl"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-label">{{ $c['label'] }}</div>
            <div class="stat-value">{{ money($c['value']) }}</div>
        </div></div></div>
    @endforeach
</div>

<h2 class="analytics-heading">{{ __('Summary') }} <span class="text-muted fw-normal small">· {{ $period['label'] }}</span></h2>
<div class="row g-3 mb-4">
    @foreach ($data['cards'] as $c)
        <div class="col-6 col-lg-4 col-xl-3">
            @if ($c['url'])<a href="{{ $c['url'] }}" class="card stat-card h-100 text-decoration-none">@else<div class="card stat-card h-100">@endif
                <div class="card-body d-flex align-items-start gap-3">
                    <span class="stat-icon bg-{{ $c['tone'] }}-subtle text-{{ $c['tone'] }}"><i class="bi {{ $c['icon'] }}"></i></span>
                    <div class="min-w-0">
                        <div class="stat-label">{{ $c['label'] }}</div>
                        <div class="stat-value">{{ $c['type'] === 'money' ? money($c['value']) : number_format((int) $c['value']) }}</div>
                        @if ($c['hint'])<div class="small text-muted analytics-hint">{{ $c['hint'] }}</div>@endif
                    </div>
                </div>
            @if ($c['url'])</a>@else</div>@endif
        </div>
    @endforeach
</div>
<p class="small text-muted mb-4"><i class="bi bi-info-circle me-1"></i>{{ __('Refunds are not tracked by the system yet, so no refund figure is shown. Money collected on an invoice that was later cancelled stays counted as collected (it was received).') }}</p>

<div class="row g-3 mb-4" id="analyticsCharts">
    @foreach ($data['charts'] as $chart)
        @include('analytics._chart', ['chart' => $chart])
    @endforeach
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>{{ __('Payment methods') }}</span>
        <a href="{{ route('reports.show', ['report' => 'payment-methods'] + $reportQuery) }}" class="small">{{ __('Open report') }}</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead><tr><th>{{ __('Method') }}</th><th class="text-end">{{ __('Receipts') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Share') }}</th></tr></thead>
            <tbody>
                @forelse ($data['methods'] as $m)
                    <tr><td>{{ $m['label'] }}</td><td class="text-end">{{ $m['n'] }}</td><td class="text-end">{{ money($m['amount']) }}</td><td class="text-end">{{ $m['share'] }}%</td></tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No payments received in this period.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@foreach ($data['sections'] as $section)
    <h2 class="analytics-heading">{{ $section['title'] }}</h2>
    @if ($section['cards'])
        <div class="row g-3 mb-4">
            @foreach ($section['cards'] as $c)
                <div class="col-6 col-lg-4 col-xl-3"><div class="card stat-card h-100"><div class="card-body d-flex align-items-start gap-3">
                    <span class="stat-icon bg-{{ $c['tone'] }}-subtle text-{{ $c['tone'] }}"><i class="bi {{ $c['icon'] }}"></i></span>
                    <div><div class="stat-label">{{ $c['label'] }}</div>
                        <div class="stat-value">{{ $c['type'] === 'money' ? money($c['value']) : ($c['type'] === 'text' ? $c['value'] : number_format((int) $c['value'])) }}</div>
                        @if ($c['hint'])<div class="small text-muted analytics-hint">{{ $c['hint'] }}</div>@endif</div>
                </div></div></div>
            @endforeach
        </div>
    @endif
    <div class="row g-3 mb-4">@foreach ($section['charts'] as $chart) @include('analytics._chart', ['chart' => $chart]) @endforeach</div>
@endforeach

<div class="card mb-4">
    <div class="card-header">{{ __('Detailed reports for the same period') }}</div>
    <div class="card-body d-flex flex-wrap gap-2">
        @foreach (['daily-collection' => 'Collection', 'outstanding-dues' => 'Outstanding', 'invoices' => 'Invoices', 'payments' => 'Payments', 'emi' => 'EMI', 'doctor-revenue' => 'Doctor-wise revenue', 'branch-revenue' => 'Branch-wise revenue', 'payment-methods' => 'Payment methods'] as $key => $label)
            <a href="{{ route('reports.show', ['report' => $key] + ($key === 'outstanding-dues' ? [] : $reportQuery)) }}" class="btn btn-sm btn-outline-secondary">{{ $label }}</a>
        @endforeach
    </div>
</div>

<script type="application/json" id="analytics-data">@json(['charts' => $data['charts'], 'sections' => $data['sections']],JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
