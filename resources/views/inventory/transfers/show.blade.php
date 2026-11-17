@extends('layouts.app')
@section('title', $transfer->transfer_number)
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.transfers.index') }}">{{ __('Transfers') }}</a></li>
    <li class="breadcrumb-item active">{{ $transfer->transfer_number }}</li>
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-4"><div class="card h-100"><div class="card-body"><dl class="row mb-0 small">
        <dt class="col-5">{{ __('Date') }}</dt><dd class="col-7">{{ format_date($transfer->transfer_date) }}</dd>
        <dt class="col-5">{{ __('From') }}</dt><dd class="col-7">{{ $transfer->fromBranch->name }}</dd>
        <dt class="col-5">{{ __('To') }}</dt><dd class="col-7">{{ $transfer->toBranch->name }}</dd>
        <dt class="col-5">{{ __('Done by') }}</dt><dd class="col-7">{{ $transfer->creator?->name ?? '—' }}</dd>
        @if ($transfer->notes)<dt class="col-5">{{ __('Notes') }}</dt><dd class="col-7">{{ $transfer->notes }}</dd>@endif
    </dl></div></div></div>
    <div class="col-lg-8"><div class="card h-100">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Item') }}</th><th class="text-end">{{ __('Quantity') }}</th><th class="text-end">{{ __('Value moved (at cost)') }}</th></tr></thead>
            <tbody>@foreach ($transfer->items as $l)
                <tr><td>{{ $l->item->name }}<div class="small text-muted">{{ $l->item->sku }}</div></td>
                    <td class="text-end">{{ \App\Support\InventoryQty::show($l->quantity) }} {{ $l->item->unit }}</td><td class="text-end">{{ money($l->value) }}</td></tr>
            @endforeach</tbody>
            <tfoot class="table-light fw-semibold"><tr><td colspan="2" class="text-end">{{ __('Total') }}</td><td class="text-end">{{ money(from_paise($transfer->items->sum(fn ($l) => to_paise($l->value)))) }}</td></tr></tfoot>
        </table></div>
    </div></div>
</div>
<p class="small text-muted mt-2"><i class="bi bi-link-45deg me-1"></i>{{ __('Each item has two linked entries in the movement history: one out of :v1 and one into :v2.', ['v1' => $transfer->fromBranch->name, 'v2' => $transfer->toBranch->name]) }}</p>
@endsection
