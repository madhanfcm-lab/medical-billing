@extends('layouts.app')
@section('title', 'Purchases')
@section('breadcrumbs')<li class="breadcrumb-item">Inventory</li><li class="breadcrumb-item active">Purchases</li>@endsection
@section('actions')@can('inventory.manage')<a href="{{ route('inventory.purchases.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New purchase</a>@endcan @endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1" for="fSupplier">Supplier</label>
        <select id="fSupplier" class="form-select form-select-sm"><option value="">All suppliers</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small mb-1" for="fStatus">Status</label>
        <select id="fStatus" class="form-select form-select-sm"><option value="">Any status</option>@foreach (\App\Enums\InventoryPurchaseStatus::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fFrom">From</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fTo">To</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset" type="button">Reset</button></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>Number</th><th>Date</th><th>Supplier</th><th>Supplier invoice</th>@if ($multi)<th>Branch</th>@endif<th class="text-end">Total</th><th>Status</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[1, 'desc']],
    ajax: { url: @json(route('inventory.purchases.index')), data: d => { d.supplier_id = $('#fSupplier').val(); d.status = $('#fStatus').val(); d.from = $('#fFrom').val(); d.to = $('#fTo').val(); } },
    columns: [{ data: 'purchase_number' }, { data: 'purchase_date', searchable: false }, { data: 'supplier', name: 'supplier' }, { data: 'supplier_invoice_no' },
        @if ($multi){ data: 'branch', name: 'branch', searchable: false },@endif
        { data: 'total_amount', searchable: false, className: 'text-end' }, { data: 'status', searchable: false }],
    language: { emptyTable: 'No purchases recorded yet.', searchPlaceholder: 'Number, supplier or invoice' }
});
$('#fSupplier, #fStatus, #fFrom, #fTo').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fSupplier, #fStatus, #fFrom, #fTo').val(''); table.ajax.reload(); });
</script>
@endpush
