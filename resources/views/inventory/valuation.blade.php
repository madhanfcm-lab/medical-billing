@extends('layouts.app')
@section('title', __('Stock valuation'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Valuation') }}</li>@endsection
@section('actions')
    @can('reports.view')<a href="{{ route('reports.show', 'inventory-stock') }}" class="btn btn-outline-primary"><i class="bi bi-file-earmark-bar-graph me-1"></i>{{ __('Report (Excel / PDF)') }}</a>@endcan
@endsection

@section('content')
<form method="GET" class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label small mb-1" for="category_id">{{ __('Category') }}</label>
        <select name="category_id" id="category_id" class="form-select form-select-sm"><option value="">{{ __('All categories') }}</option>
            @foreach ($categories as $c)<option value="{{ $c->id }}" @selected($categoryId === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-auto"><button class="btn btn-sm btn-primary px-3">{{ __('Apply') }}</button> <a href="{{ route('inventory.valuation') }}" class="btn btn-sm btn-light">{{ __('Reset') }}</a></div>
    <div class="col text-end"><span class="text-muted small">{{ __('Total stock value') }}</span> <strong class="fs-5">{{ money($total) }}</strong></div>
</div></form>

<div class="card">
    @if ($rows->isEmpty())
        <div class="card-body">@include('partials.empty', ['icon' => 'bi-currency-rupee', 'text' => __('No stock on hand to value.')])</div>
    @else
    <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>{{ __('Item') }}</th><th>{{ __('Category') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th class="text-end">{{ __('Quantity') }}</th><th class="text-end">{{ __('Average cost') }}</th><th class="text-end">{{ __('Value') }}</th></tr></thead>
        <tbody>@foreach ($rows as $r)
            <tr><td><a href="{{ route('inventory.items.show', $r->item_id) }}">{{ $r->name }}</a><div class="small text-muted">{{ $r->sku }}</div></td><td>{{ $r->category ?? '—' }}</td>@if ($multi)<td>{{ $r->branch }}</td>@endif
                <td class="text-end">{{ \App\Support\InventoryQty::show($r->quantity) }} {{ $r->unit }}</td><td class="text-end">{{ money($r->avg_cost) }}</td><td class="text-end">{{ money($r->value) }}</td></tr>
        @endforeach</tbody>
        <tfoot class="table-light fw-semibold"><tr><td colspan="{{ $multi ? 5 : 4 }}" class="text-end">{{ __('Total') }}</td><td class="text-end">{{ money($total) }}</td></tr></tfoot>
    </table></div>
    @endif
</div>
<p class="small text-muted mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>{{ __('Valuation method:') }} <strong>{{ __('moving weighted average cost') }}</strong> {{ __('per item per branch. Each receipt adds what was paid; each removal takes the current average. Stock is valued before tax.') }}</p>
@endsection
