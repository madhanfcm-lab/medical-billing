@extends('layouts.app')
@section('title', $return->return_number)
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.returns.index') }}">{{ __('Purchase returns') }}</a></li>
    <li class="breadcrumb-item active">{{ $return->return_number }}</li>
@endsection

@section('content')
@php $diff = to_paise($return->price_difference); @endphp
<div class="row g-3">
    <div class="col-lg-4"><div class="card h-100"><div class="card-body"><dl class="row mb-0 small">
        <dt class="col-5">{{ __('Date') }}</dt><dd class="col-7">{{ format_date($return->return_date) }}</dd>
        <dt class="col-5">{{ __('Purchase') }}</dt><dd class="col-7"><a href="{{ route('inventory.purchases.show', $return->purchase_id) }}">{{ $return->purchase?->purchase_number }}</a></dd>
        <dt class="col-5">{{ __('Supplier') }}</dt><dd class="col-7">{{ $return->purchase?->supplier?->name ?? '—' }}</dd>
        <dt class="col-5">{{ __('Branch') }}</dt><dd class="col-7">{{ $return->branch?->name }}</dd>
        <dt class="col-5">{{ __('Credit note') }}</dt><dd class="col-7">{{ $return->credit_note_no ?? '—' }}</dd>
        <dt class="col-5">{{ __('Reason') }}</dt><dd class="col-7">{{ $return->reason }}</dd>
        <dt class="col-5">{{ __('Done by') }}</dt><dd class="col-7">{{ $return->creator?->name ?? '—' }}</dd>
        @if ($return->notes)<dt class="col-5">{{ __('Notes') }}</dt><dd class="col-7">{{ $return->notes }}</dd>@endif
    </dl></div></div></div>
    <div class="col-lg-8"><div class="card h-100">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Item') }}</th><th class="text-end">{{ __('Quantity') }}</th><th class="text-end">{{ __('Supplier credit') }}</th><th class="text-end">{{ __('Left stock at (average cost)') }}</th><th class="text-end">{{ __('Price difference') }}</th></tr></thead>
            <tbody>@foreach ($return->items as $l)
                <tr><td>{{ $l->item->name }}<div class="small text-muted">{{ $l->item->sku }}</div></td>
                    <td class="text-end">{{ \App\Support\InventoryQty::show($l->quantity) }} {{ $l->item->unit }}</td>
                    <td class="text-end">{{ money($l->credit_value) }}<div class="small text-muted">@ {{ money($l->unit_cost) }}</div></td>
                    <td class="text-end">{{ money($l->carrying_value) }}</td><td class="text-end">{{ money($l->price_difference) }}</td></tr>
            @endforeach</tbody>
            <tfoot class="table-light fw-semibold"><tr><td colspan="2" class="text-end">{{ __('Total') }}</td><td class="text-end">{{ money($return->credit_value) }}</td><td class="text-end">{{ money($return->carrying_value) }}</td><td class="text-end {{ $diff < 0 ? 'text-danger' : 'text-success' }}">{{ money($return->price_difference) }}</td></tr></tfoot>
        </table></div>
    </div></div>
</div>
<p class="small text-muted mt-2"><i class="bi bi-info-circle me-1"></i>{{ __('A positive price difference is a gain, a negative one a loss; both appear in the profit and loss under Inventory cost. The supplier credit is for information: the app does not track what you owe suppliers.') }}</p>
@endsection
