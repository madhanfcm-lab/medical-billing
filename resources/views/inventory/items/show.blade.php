@extends('layouts.app')
@section('title', $item->name)
@section('breadcrumbs')
    <li class="breadcrumb-item">Inventory</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.items.index') }}">Items</a></li>
    <li class="breadcrumb-item active">{{ $item->sku }}</li>
@endsection
@section('actions')
    @can('inventory.manage')<a href="{{ route('inventory.items.edit', $item) }}" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>Edit</a>@endcan
    @can('inventory.adjust')<a href="{{ route('inventory.adjustments.create', ['item' => $item->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-sliders me-1"></i>Adjust stock</a>@endcan
@endsection

@section('content')
@php $q = fn ($v) => \App\Support\InventoryQty::show($v); @endphp
<div class="row g-3 mb-3">
    <div class="col-lg-4"><div class="card h-100"><div class="card-body">
        <dl class="row mb-0 small">
            <dt class="col-5">Code</dt><dd class="col-7">{{ $item->sku }}</dd>
            <dt class="col-5">Category</dt><dd class="col-7">{{ $item->category?->name ?? '—' }}</dd>
            <dt class="col-5">Unit</dt><dd class="col-7">{{ $item->unit }}</dd>
            <dt class="col-5">Minimum level</dt><dd class="col-7">{{ (float) $item->min_stock > 0 ? $q($item->min_stock).' '.$item->unit : 'No alert' }}</dd>
            <dt class="col-5">Usual cost</dt><dd class="col-7">{{ money($item->cost_price) }}</dd>
            <dt class="col-5">Tracking</dt><dd class="col-7">{{ collect([$item->track_batches ? 'Batch' : null, $item->track_expiry ? 'Expiry' : null])->filter()->implode(' + ') ?: 'Quantity only' }}</dd>
            <dt class="col-5">Status</dt><dd class="col-7">@include('partials.active-badge', ['active' => $item->is_active])</dd>
        </dl>
        @if ($item->description)<p class="small text-muted mt-3 mb-0">{{ $item->description }}</p>@endif
    </div></div></div>
    <div class="col-lg-8"><div class="card h-100">
        <div class="card-header">Stock by branch</div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Branch</th><th class="text-end">In stock</th><th class="text-end">Average cost</th><th class="text-end">Value</th></tr></thead>
            <tbody>
            @foreach ($branches as $b)
                @php
                    $s = $stocks->get($b->id); $qty = (float) ($s->quantity ?? 0);
                    $low = $item->is_active && (float) $item->min_stock > 0 && $qty <= (float) $item->min_stock;
                @endphp
                <tr><td>{{ $b->name }}</td>
                    <td class="text-end {{ $low ? 'text-danger fw-semibold' : '' }}">{{ $q($s->quantity ?? 0) }} {{ $item->unit }} @if ($low)<span class="badge bg-danger-subtle text-danger">Low</span>@endif</td>
                    <td class="text-end">{{ $qty > 0 ? money(from_paise(\App\Support\InventoryQty::unitCost(to_paise($s->value), \App\Support\InventoryQty::milli($qty)))) : '—' }}</td>
                    <td class="text-end">{{ money($s->value ?? 0) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </div></div>
</div>

@if ($item->tracksLots())
<div class="card mb-3">
    <div class="card-header">Batches on the shelf</div>
    @if ($batches->isEmpty())
        <div class="card-body">@include('partials.empty', ['icon' => 'bi-upc-scan', 'text' => 'No batches with stock left.'])</div>
    @else
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Batch</th><th>Branch</th><th>Expiry</th><th class="text-end">Quantity</th></tr></thead>
            <tbody>@foreach ($batches as $b)
                <tr><td>{{ $b->batch_no ?? '—' }}</td><td>{{ $b->branch?->name }}</td>
                    <td class="{{ $b->isExpired() ? 'inventory-expired' : '' }}">{{ $b->expiry_date ? format_date($b->expiry_date) : '—' }} @if ($b->isExpired())<span class="badge bg-danger">Expired</span>@endif</td>
                    <td class="text-end">{{ $q($b->quantity) }} {{ $item->unit }}</td></tr>
            @endforeach</tbody></table></div>
    @endif
</div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between"><span>Recent movements</span><a href="{{ route('inventory.movements.index', ['item_id' => $item->id]) }}" class="small">Full history</a></div>
    @if ($movements->isEmpty())
        <div class="card-body">@include('partials.empty', ['icon' => 'bi-journal-text', 'text' => 'No stock has moved for this item yet.'])</div>
    @else
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Date</th><th>What</th><th class="text-end">Quantity</th><th class="text-end">Balance</th><th>Branch</th><th>Reason</th><th>By</th></tr></thead>
            <tbody>@foreach ($movements as $m)
                <tr><td>{{ format_date($m->occurred_on) }}</td><td><span class="badge {{ $m->type->badge() }}">{{ $m->type->label() }}</span></td>
                    <td class="text-end {{ $m->type->direction() > 0 ? 'inventory-ledger-in' : 'inventory-ledger-out' }}">{{ $m->type->direction() > 0 ? '+' : '-' }}{{ $q(abs((float) $m->quantity)) }}</td>
                    <td class="text-end">{{ $q($m->balance_after) }}</td><td>{{ $m->branch?->name }}</td><td>{{ $m->reason ?? '—' }}</td><td>{{ $m->user?->name ?? '—' }}</td></tr>
            @endforeach</tbody></table></div>
    @endif
</div>
@endsection
