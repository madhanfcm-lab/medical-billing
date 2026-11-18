@extends('layouts.app')
@section('title', __('Purchase returns'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Purchase returns') }}</li>@endsection
@section('actions')@can('inventory.manage')<a href="{{ route('inventory.purchases.index') }}" class="btn btn-outline-primary"><i class="bi bi-cart-check me-1"></i>{{ __('Pick a purchase to return from') }}</a>@endcan @endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fFrom">{{ __('From') }}</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fTo">{{ __('To') }}</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset" type="button">{{ __('Reset') }}</button></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Purchase') }}</th><th>{{ __('Supplier') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th class="text-end">{{ __('Supplier credit') }}</th><th class="text-end">{{ __('Price difference') }}</th></tr></thead>
    </table>
</div></div>
<p class="small text-muted mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>{{ __('Goods leave stock at the current average cost. The price difference (supplier credit less that cost) is shown in the profit and loss under Inventory cost. The app does not track supplier accounts, so the credit is for information.') }}</p>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[1, 'desc']],
    ajax: { url: @json(route('inventory.returns.index')), data: d => { d.from = $('#fFrom').val(); d.to = $('#fTo').val(); } },
    columns: [{ data: 'return_number' }, { data: 'return_date', searchable: false }, { data: 'purchase', name: 'purchase' }, { data: 'supplier', name: 'supplier' },
        @if ($multi){ data: 'branch', name: 'branch', searchable: false },@endif
        { data: 'credit_value', searchable: false, className: 'text-end' }, { data: 'price_difference', searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No purchase returns recorded yet. Open a received purchase to return goods from it.', searchPlaceholder: 'Number, purchase or supplier' }
});
$('#fFrom, #fTo').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fFrom, #fTo').val(''); table.ajax.reload(); });
</script>
@endpush
