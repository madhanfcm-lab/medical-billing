@extends('layouts.app')
@section('title', __('Stock movements'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Movements') }}</li>@endsection
@section('actions')
    @can('inventory.adjust')<a href="{{ route('inventory.adjustments.create') }}" class="btn btn-outline-primary"><i class="bi bi-sliders me-1"></i>{{ __('Adjust stock') }}</a>@endcan
@endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1" for="fItem">{{ __('Item') }}</label>
        <select id="fItem" class="form-select form-select-sm"><option value="">{{ __('All items') }}</option>@foreach ($items as $i)<option value="{{ $i->id }}" @selected((string) request('item_id') === (string) $i->id)>{{ $i->name }} ({{ $i->sku }})</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small mb-1" for="fType">{{ __('What') }}</label>
        <select id="fType" class="form-select form-select-sm"><option value="">{{ __('All types') }}</option>@foreach ($types as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fFrom">{{ __('From') }}</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fTo">{{ __('To') }}</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset" type="button">{{ __('Reset') }}</button></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Item') }}</th><th>{{ __('What') }}</th><th class="text-end">{{ __('Quantity') }}</th><th class="text-end">{{ __('Balance') }}</th><th class="text-end">{{ __('Value') }}</th>@if ($multi)<th>{{ __('Branch') }}</th>@endif<th>{{ __('Batch') }}</th><th>{{ __('Reason') }}</th><th>{{ __('By') }}</th>@if ($canReverse)<th></th>@endif</tr></thead>
    </table>
</div></div>
@if ($canReverse)
<div class="modal fade" id="reverseUsage" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" action="#" id="reverseForm" class="modal-content" data-loading-form novalidate>
    @csrf
    <div class="modal-header"><h5 class="modal-title">{{ __('Reverse this usage') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12 small" id="reverseWhat"></div>
        <div class="col-12 small text-muted">{{ __('The stock comes back at the value it left with, so the inventory cost of the period falls by that amount. The original entry stays in the history, and a usage can be reversed only once.') }}</div>
        <div class="col-12">@include('partials.field', ['name' => 'reason', 'label' => __('Reason'), 'required' => true, 'maxlength' => 200, 'msg' => 'Please say why this usage is reversed.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'date', 'label' => __('Date of reversal'), 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])</div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Reverse usage') }}</button></div>
</form></div></div>
@endif
<p class="small text-muted mt-2 mb-0"><i class="bi bi-lock me-1"></i>{{ __('The movement history is permanent: entries cannot be edited or deleted. A mistake is fixed by recording a correction.') }}</p>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('inventory.movements.index')), data: d => { d.item_id = $('#fItem').val(); d.type = $('#fType').val(); d.from = $('#fFrom').val(); d.to = $('#fTo').val(); } },
    columns: [{ data: 'occurred_on', searchable: false }, { data: 'item', name: 'item' }, { data: 'type', searchable: false }, { data: 'quantity', searchable: false, className: 'text-end' },
        { data: 'balance_after', searchable: false, className: 'text-end' }, { data: 'value_change', searchable: false, className: 'text-end' },
        @if ($multi){ data: 'branch', name: 'branch', searchable: false },@endif
        { data: 'batch', name: 'batch', searchable: false }, { data: 'reason' }, { data: 'user', name: 'user', searchable: false }@if ($canReverse), { data: 'actions', orderable: false, searchable: false }@endif],
    language: { emptyTable: 'No stock movements match.', searchPlaceholder: 'Item or reason' }
});
$(document).on('click', '.js-reverse-usage', function () {
    $('#reverseForm').attr('action', $(this).data('url'));
    $('#reverseWhat').text($(this).data('item') + ' · ' + $(this).data('qty'));
    bootstrap.Modal.getOrCreateInstance(document.getElementById('reverseUsage')).show();
});
$('#fItem, #fType, #fFrom, #fTo').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fItem, #fType, #fFrom, #fTo').val(''); table.ajax.reload(); });
</script>
@endpush
