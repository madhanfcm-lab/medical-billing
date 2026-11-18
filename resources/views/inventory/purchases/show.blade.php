@extends('layouts.app')
@section('title', $purchase->purchase_number)
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.purchases.index') }}">{{ __('Purchases') }}</a></li>
    <li class="breadcrumb-item active">{{ $purchase->purchase_number }}</li>
@endsection
@section('actions')
    @if ($purchase->status === \App\Enums\InventoryPurchaseStatus::Received)
        @can('create', [\App\Models\InventoryPurchaseReturn::class, $purchase])
            <a href="{{ route('inventory.purchases.returns.create', $purchase) }}" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up me-1"></i>{{ __('Return goods') }}</a>
        @endcan
    @endif
    @if ($purchase->isOrdered())
        @can('inventory.manage')
            <button type="button" class="btn btn-success js-action" data-url="{{ route('inventory.purchases.receive', $purchase) }}" data-method="POST"
                data-title="Mark {{ e($purchase->purchase_number) }} as received?" data-text="The items will be added to {{ e($purchase->branch?->name) }}'s stock. This cannot be undone (use an adjustment to correct it)."><i class="bi bi-box-arrow-in-down me-1"></i>{{ __('Mark received') }}</button>
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelPurchase"><i class="bi bi-x-circle me-1"></i>{{ __('Cancel purchase') }}</button>
        @endcan
    @endif
@endsection

@section('content')
@include('inventory.partials.errors')
<div class="row g-3 mb-3">
    <div class="col-lg-5"><div class="card h-100"><div class="card-body"><dl class="row mb-0 small">
        <dt class="col-5">{{ __('Status') }}</dt><dd class="col-7"><span class="badge {{ $purchase->status->badge() }}">{{ $purchase->status->label() }}</span></dd>
        <dt class="col-5">{{ __('Supplier') }}</dt><dd class="col-7">{{ $purchase->supplier?->name }}</dd>
        <dt class="col-5">{{ __('Supplier invoice') }}</dt><dd class="col-7">{{ $purchase->supplier_invoice_no ?? '—' }}</dd>
        <dt class="col-5">{{ __('Purchase date') }}</dt><dd class="col-7">{{ format_date($purchase->purchase_date) }}</dd>
        <dt class="col-5">{{ __('Branch') }}</dt><dd class="col-7">{{ $purchase->branch?->name }}</dd>
        @if ($purchase->received_on)<dt class="col-5">{{ __('Received') }}</dt><dd class="col-7">{{ format_date($purchase->received_on) }} by {{ $purchase->receiver?->name ?? '—' }}</dd>@endif
        @if ($purchase->cancel_reason)<dt class="col-5">{{ __('Cancelled because') }}</dt><dd class="col-7">{{ $purchase->cancel_reason }}</dd>@endif
        <dt class="col-5">{{ __('Entered by') }}</dt><dd class="col-7">{{ $purchase->creator?->name ?? '—' }}</dd>
        @if ($purchase->notes)<dt class="col-5">{{ __('Notes') }}</dt><dd class="col-7">{{ $purchase->notes }}</dd>@endif
    </dl></div></div></div>
    <div class="col-lg-7"><div class="card h-100">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Item') }}</th><th>{{ __('Batch / expiry') }}</th><th class="text-end">{{ __('Quantity') }}</th><th class="text-end">{{ __('Cost') }}</th><th class="text-end">{{ __('Line total') }}</th></tr></thead>
            <tbody>@foreach ($purchase->items as $l)
                <tr><td>{{ $l->item->name }}<div class="small text-muted">{{ $l->item->sku }}</div></td>
                    <td class="small">{{ trim(($l->batch_no ?? '').($l->expiry_date ? ' · exp '.format_date($l->expiry_date) : '')) ?: '—' }}</td>
                    <td class="text-end">{{ \App\Support\InventoryQty::show($l->quantity) }} {{ $l->item->unit }}</td>
                    <td class="text-end">{{ money($l->unit_cost) }}</td><td class="text-end">{{ money($l->line_total) }}</td></tr>
            @endforeach</tbody>
            <tfoot class="table-light">
                <tr><td colspan="4" class="text-end">{{ __('Subtotal') }}</td><td class="text-end">{{ money($purchase->subtotal) }}</td></tr>
                <tr><td colspan="4" class="text-end">{{ __('Tax') }}</td><td class="text-end">{{ money($purchase->tax_amount) }}</td></tr>
                <tr class="fw-semibold"><td colspan="4" class="text-end">{{ __('Total') }}</td><td class="text-end">{{ money($purchase->total_amount) }}</td></tr>
            </tfoot>
        </table></div>
    </div></div>
</div>

@if ($purchase->returns->isNotEmpty())
<div class="card mb-3"><div class="card-header">{{ __('Returns to the supplier') }}</div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>{{ __('Return') }}</th><th>{{ __('Date') }}</th><th>{{ __('Reason') }}</th><th class="text-end">{{ __('Supplier credit') }}</th><th class="text-end">{{ __('Price difference') }}</th></tr></thead>
        <tbody>@foreach ($purchase->returns as $r)
            <tr><td><a href="{{ route('inventory.returns.show', $r) }}" class="fw-semibold">{{ $r->return_number }}</a></td><td>{{ format_date($r->return_date) }}</td><td>{{ $r->reason }}</td><td class="text-end">{{ money($r->credit_value) }}</td><td class="text-end">{{ money($r->price_difference) }}</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
@endif

@if ($purchase->isOrdered())
@can('inventory.manage')
<div class="modal fade" id="cancelPurchase" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" action="{{ route('inventory.purchases.cancel', $purchase) }}" class="modal-content" data-loading-form novalidate>
    @csrf
    <div class="modal-header"><h5 class="modal-title">{{ __('Cancel :v1', ['v1' => $purchase->purchase_number]) }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body">@include('partials.field', ['name' => 'reason', 'label' => __('Reason'), 'required' => true, 'maxlength' => 255, 'msg' => 'Please say why it is cancelled.'])</div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Keep it') }}</button><button class="btn btn-danger">{{ __('Cancel purchase') }}</button></div>
</form></div></div>
@endcan
@endif
@endsection
