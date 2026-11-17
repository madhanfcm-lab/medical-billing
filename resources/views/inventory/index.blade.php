@extends('layouts.app')
@section('title', __('Stock overview'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Overview') }}</li>@endsection
@section('actions')
    @can('inventory.manage')
        <a href="{{ route('inventory.usage.create') }}" class="btn btn-outline-primary"><i class="bi bi-dash-circle me-1"></i>{{ __('Record usage') }}</a>
        <a href="{{ route('inventory.purchases.create') }}" class="btn btn-primary"><i class="bi bi-cart-plus me-1"></i>{{ __('New purchase') }}</a>
    @endcan
@endsection

@section('content')
<div class="row g-3 mb-4">
    @foreach ([
        ['Active items', $summary['items'], 'bi-box-seam', 'primary', route('inventory.items.index')],
        ['Low stock', $summary['low'], 'bi-exclamation-triangle', $summary['low'] ? 'danger' : 'success', route('inventory.alerts')],
        ['Expired lots', $summary['expired'], 'bi-calendar-x', $summary['expired'] ? 'danger' : 'success', route('inventory.alerts').'#expired'],
        ['Expiring soon', $summary['expiring'], 'bi-hourglass-split', $summary['expiring'] ? 'warning' : 'success', route('inventory.alerts').'#soon'],
        ['Stock value', money($summary['value']), 'bi-currency-rupee', 'info', route('inventory.valuation')],
    ] as [$label, $value, $icon, $tone, $url])
        <div class="col-6 col-lg"><a href="{{ $url }}" class="card stat-card inventory-stat h-100 text-decoration-none text-body"><div class="card-body py-3 d-flex gap-3 align-items-center">
            <span class="stat-icon bg-{{ $tone }}-subtle text-{{ $tone }} flex-shrink-0"><i class="bi {{ $icon }}"></i></span>
            <div><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div></div>
        </div></a></div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-lg-6"><div class="card h-100">
        <div class="card-header d-flex justify-content-between"><span>{{ __('Running low') }}</span><a href="{{ route('inventory.alerts') }}" class="small">{{ __('See all') }}</a></div>
        @if ($low->isEmpty())
            <div class="card-body">@include('partials.empty', ['icon' => 'bi-check-circle', 'text' => __('Nothing is below its minimum level.')])</div>
        @else
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>{{ __('Item') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th class="text-end">{{ __('In stock') }}</th><th class="text-end">{{ __('Minimum') }}</th></tr></thead>
                <tbody>@foreach ($low as $r)
                    <tr><td><a href="{{ route('inventory.items.show', $r->item) }}">{{ $r->item->name }}</a></td>@if ($multi)<td>{{ $r->branch->name }}</td>@endif
                        <td class="text-end text-danger fw-semibold">{{ \App\Support\InventoryQty::show($r->quantity) }} {{ $r->item->unit }}</td>
                        <td class="text-end">{{ \App\Support\InventoryQty::show($r->min_stock) }}</td></tr>
                @endforeach</tbody></table></div>
        @endif
    </div></div>
    <div class="col-lg-6"><div class="card h-100">
        <div class="card-header d-flex justify-content-between"><span>{{ __('Expired and expiring') }}</span><a href="{{ route('inventory.alerts') }}" class="small">{{ __('See all') }}</a></div>
        @if ($expiring->isEmpty())
            <div class="card-body">@include('partials.empty', ['icon' => 'bi-check-circle', 'text' => __('No lots are expired or close to expiry.')])</div>
        @else
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>{{ __('Item') }}</th><th>{{ __('Batch') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th>{{ __('Expiry') }}</th><th class="text-end">{{ __('Qty') }}</th></tr></thead>
                <tbody>@foreach ($expiring as $b)
                    <tr><td><a href="{{ route('inventory.items.show', $b->item_id) }}">{{ $b->item->name }}</a></td><td>{{ $b->batch_no ?? '—' }}</td>@if ($multi)<td>{{ $b->branch->name }}</td>@endif
                        <td class="{{ $b->isExpired() ? 'inventory-expired' : 'inventory-soon' }}">{{ format_date($b->expiry_date) }}</td>
                        <td class="text-end">{{ \App\Support\InventoryQty::show($b->quantity) }}</td></tr>
                @endforeach</tbody></table></div>
        @endif
    </div></div>
    <div class="col-12"><div class="card">
        <div class="card-header d-flex justify-content-between"><span>{{ __('Latest movements') }}</span><a href="{{ route('inventory.movements.index') }}" class="small">{{ __('Full history') }}</a></div>
        @if ($recent->isEmpty())
            <div class="card-body">@include('partials.empty', ['icon' => 'bi-journal-text', 'text' => __('No stock has moved yet. Add items, then record a purchase to start.')])</div>
        @else
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>{{ __('Date') }}</th><th>{{ __('Item') }}</th><th>{{ __('What') }}</th><th class="text-end">{{ __('Quantity') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th>{{ __('By') }}</th></tr></thead>
                <tbody>@foreach ($recent as $m)
                    <tr><td>{{ format_date($m->occurred_on) }}</td><td>{{ $m->item->name }}</td><td><span class="badge {{ $m->type->badge() }}">{{ $m->type->label() }}</span></td>
                        <td class="text-end {{ $m->type->direction() > 0 ? 'inventory-ledger-in' : 'inventory-ledger-out' }}">{{ $m->type->direction() > 0 ? '+' : '-' }}{{ \App\Support\InventoryQty::show(abs((float) $m->quantity)) }} {{ $m->item->unit }}</td>
                        @if ($multi)<td>{{ $m->branch?->name }}</td>@endif<td>{{ $m->user?->name ?? '—' }}</td></tr>
                @endforeach</tbody></table></div>
        @endif
    </div></div>
</div>
@endsection
