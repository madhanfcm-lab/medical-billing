@extends('layouts.app')
@section('title', __('Return goods to supplier'))
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.purchases.index') }}">{{ __('Purchases') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.purchases.show', $purchase) }}">{{ $purchase->purchase_number }}</a></li>
    <li class="breadcrumb-item active">{{ __('Return goods') }}</li>
@endsection

@section('content')
@include('inventory.partials.errors')
<form method="POST" action="{{ route('inventory.purchases.returns.store', $purchase) }}" novalidate data-loading-form>
    @csrf
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-3"><label class="form-label">{{ __('Purchase') }}</label><div class="form-control-plaintext fw-semibold">{{ $purchase->purchase_number }} · {{ $purchase->supplier?->name }}</div></div>
        <div class="col-md-3"><label class="form-label">{{ __('Goods leave stock at') }}</label><div class="form-control-plaintext fw-semibold">{{ $purchase->branch?->name }}</div></div>
        <div class="col-md-3">@include('partials.field', ['name' => 'return_date', 'label' => __('Date returned'), 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'credit_note_no', 'label' => __('Supplier credit note no.'), 'maxlength' => 60, 'msg' => ''])</div>
        <div class="col-md-8">@include('partials.field', ['name' => 'reason', 'label' => __('Reason'), 'required' => true, 'maxlength' => 255, 'placeholder' => __('e.g. damaged on arrival, wrong item'), 'msg' => 'Please say why the goods are going back.'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'notes', 'label' => __('Notes'), 'maxlength' => 500, 'msg' => ''])</div>
    </div></div>
    <div class="card mb-3">
        <div class="card-header">{{ __('Quantities to return') }}</div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Item') }}</th><th class="text-end">{{ __('Received') }}</th><th class="text-end">{{ __('Can still be returned') }}</th><th class="text-end">{{ __('In stock now') }}</th><th class="text-end">{{ __('Cost on this purchase') }}</th><th style="width:11rem">{{ __('Return quantity') }}</th></tr></thead>
            <tbody>
            @foreach ($purchase->items as $i => $l)
                @php
                    $left = \App\Support\InventoryQty::column($returnable[$l->id] ?? 0);
                    $have = $onHand[$l->item_id] ?? '0.000';
                    $max = min((float) $left, (float) $have);
                @endphp
                <tr>
                    <td>{{ $l->item->name }}<div class="small text-muted">{{ $l->item->sku }}</div><input type="hidden" name="lines[{{ $i }}][purchase_item_id]" value="{{ $l->id }}"></td>
                    <td class="text-end">{{ \App\Support\InventoryQty::show($l->quantity) }} {{ $l->item->unit }}</td>
                    <td class="text-end">{{ \App\Support\InventoryQty::show($left) }}</td>
                    <td class="text-end">{{ \App\Support\InventoryQty::show($have) }}</td>
                    <td class="text-end">{{ money($l->unit_cost) }}</td>
                    <td>
                        @if ($max > 0)
                            <input type="number" step="0.001" min="0" max="{{ $max }}" name="lines[{{ $i }}][quantity]" value="{{ old('lines.'.$i.'.quantity') }}" class="form-control form-control-sm text-end" aria-label="{{ __('Return quantity for :v1', ['v1' => $l->item->name]) }}">
                            <div class="form-text">{{ __('Up to :v1', ['v1' => \App\Support\InventoryQty::show(\App\Support\InventoryQty::column((int) round($max * 1000)))]) }}</div>
                        @else
                            <span class="small text-muted">{{ (float) $left <= 0 ? __('Already fully returned') : __('None left in stock') }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="card-footer small text-muted">{{ __('You can return at most what this purchase delivered less earlier returns, and never more than is in stock now (stock that has been used cannot go back). The goods leave stock at the current average cost; the supplier credit is the quantity times the cost on this purchase, and any difference shows in the profit and loss under Inventory cost.') }}</div>
    </div>
    <div class="d-flex justify-content-between">
        <a href="{{ route('inventory.purchases.show', $purchase) }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary"><i class="bi bi-box-arrow-up me-1"></i>{{ __('Record return') }}</button>
    </div>
</form>
@endsection
