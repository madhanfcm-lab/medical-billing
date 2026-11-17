@extends('layouts.app')
@section('title', __('Stock alerts'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Alerts') }}</li>@endsection

@section('content')
@php $q = fn ($v) => \App\Support\InventoryQty::show($v); @endphp
<div class="card mb-4" id="low">
    <div class="card-header d-flex justify-content-between"><span>{{ __('Low stock') }}</span><span class="small text-muted fw-normal">{{ __(':v1 :v2 at or below the minimum', ['v1' => $low->count(), 'v2' => \Illuminate\Support\Str::plural('item', $low->count())]) }}</span></div>
    @if ($low->isEmpty())
        <div class="card-body">@include('partials.empty', ['icon' => 'bi-check-circle', 'text' => __('Nothing is below its minimum level.')])</div>
    @else
        <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Item') }}</th><th>{{ __('Category') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th class="text-end">{{ __('In stock') }}</th><th class="text-end">{{ __('Minimum') }}</th><th class="text-end">{{ __('Short by') }}</th><th></th></tr></thead>
            <tbody>@foreach ($low as $r)
                <tr><td><a href="{{ route('inventory.items.show', $r->item) }}">{{ $r->item->name }}</a><div class="small text-muted">{{ $r->item->sku }}</div></td>
                    <td>{{ $r->item->category?->name ?? '—' }}</td>@if ($multi)<td>{{ $r->branch->name }}</td>@endif
                    <td class="text-end text-danger fw-semibold">{{ $q($r->quantity) }} {{ $r->item->unit }}</td>
                    <td class="text-end">{{ $q($r->min_stock) }}</td>
                    <td class="text-end">{{ $q(max(0, (float) $r->min_stock - (float) $r->quantity)) }}</td>
                    <td class="text-end">@can('inventory.manage')<a href="{{ route('inventory.purchases.create') }}" class="btn btn-sm btn-outline-primary">{{ __('Buy') }}</a>@endcan</td></tr>
            @endforeach</tbody></table></div>
    @endif
</div>

@foreach ([['expired', 'Expired stock', $expired, 'No expired stock is on the shelf.', 'inventory-expired'], ['soon', 'Expiring within '.$days.' days', $soon, 'Nothing is close to expiry.', 'inventory-soon']] as [$anchor, $title, $rows, $emptyText, $tone])
<div class="card mb-4" id="{{ $anchor }}">
    <div class="card-header d-flex justify-content-between"><span>{{ $title }}</span><span class="small text-muted fw-normal">{{ $rows->count() }} {{ \Illuminate\Support\Str::plural('batch', $rows->count()) }}</span></div>
    @if ($rows->isEmpty())
        <div class="card-body">@include('partials.empty', ['icon' => 'bi-check-circle', 'text' => $emptyText])</div>
    @else
        <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Item') }}</th><th>{{ __('Batch') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th>{{ __('Expiry') }}</th><th class="text-end">{{ __('Quantity') }}</th><th></th></tr></thead>
            <tbody>@foreach ($rows as $b)
                <tr><td><a href="{{ route('inventory.items.show', $b->item_id) }}">{{ $b->item->name }}</a></td><td>{{ $b->batch_no ?? '—' }}</td>@if ($multi)<td>{{ $b->branch->name }}</td>@endif
                    <td class="{{ $tone }}">{{ format_date($b->expiry_date) }}</td><td class="text-end">{{ $q($b->quantity) }} {{ $b->item->unit }}</td>
                    <td class="text-end">@if ($anchor === 'expired')@can('inventory.adjust')<a href="{{ route('inventory.adjustments.create', ['item' => $b->item_id, 'type' => 'expired']) }}" class="btn btn-sm btn-outline-danger">{{ __('Write off') }}</a>@endcan @endif</td></tr>
            @endforeach</tbody></table></div>
    @endif
</div>
@endforeach
@can('inventory.adjust')<p class="small text-muted">{{ __('The warning window and the rule for negative stock are in') }} <a href="{{ route('inventory.settings.edit') }}">{{ __('Stock settings') }}</a>.</p>@endcan
@endsection
