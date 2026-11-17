@extends('layouts.app')
@section('title', 'Stock movements')
@section('breadcrumbs')<li class="breadcrumb-item">Inventory</li><li class="breadcrumb-item active">Movements</li>@endsection
@section('actions')
    @can('inventory.adjust')<a href="{{ route('inventory.adjustments.create') }}" class="btn btn-outline-primary"><i class="bi bi-sliders me-1"></i>Adjust stock</a>@endcan
@endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1" for="fItem">Item</label>
        <select id="fItem" class="form-select form-select-sm"><option value="">All items</option>@foreach ($items as $i)<option value="{{ $i->id }}" @selected((string) request('item_id') === (string) $i->id)>{{ $i->name }} ({{ $i->sku }})</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small mb-1" for="fType">What</label>
        <select id="fType" class="form-select form-select-sm"><option value="">All types</option>@foreach ($types as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fFrom">From</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fTo">To</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset" type="button">Reset</button></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>Date</th><th>Item</th><th>What</th><th class="text-end">Quantity</th><th class="text-end">Balance</th><th class="text-end">Value</th>@if ($multi)<th>Branch</th>@endif<th>Batch</th><th>Reason</th><th>By</th></tr></thead>
    </table>
</div></div>
<p class="small text-muted mt-2 mb-0"><i class="bi bi-lock me-1"></i>The movement history is permanent: entries cannot be edited or deleted. A mistake is fixed by recording a correction.</p>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('inventory.movements.index')), data: d => { d.item_id = $('#fItem').val(); d.type = $('#fType').val(); d.from = $('#fFrom').val(); d.to = $('#fTo').val(); } },
    columns: [{ data: 'occurred_on', searchable: false }, { data: 'item', name: 'item' }, { data: 'type', searchable: false }, { data: 'quantity', searchable: false, className: 'text-end' },
        { data: 'balance_after', searchable: false, className: 'text-end' }, { data: 'value_change', searchable: false, className: 'text-end' },
        @if ($multi){ data: 'branch', name: 'branch', searchable: false },@endif
        { data: 'batch', name: 'batch', searchable: false }, { data: 'reason' }, { data: 'user', name: 'user', searchable: false }],
    language: { emptyTable: 'No stock movements match.', searchPlaceholder: 'Item or reason' }
});
$('#fItem, #fType, #fFrom, #fTo').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fItem, #fType, #fFrom, #fTo').val(''); table.ajax.reload(); });
</script>
@endpush
