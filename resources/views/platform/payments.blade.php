@extends('layouts.app')
@section('title', 'Payments received')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">Customers</a></li>
    <li class="breadcrumb-item active">Payments received</li>
@endsection

@section('content')
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4"><div class="card mini-stat h-100"><div class="stat-label">This month</div><div class="v text-success">{{ money($month) }}</div></div></div>
    <div class="col-6 col-md-4"><div class="card mini-stat h-100"><div class="stat-label">All time</div><div class="v">{{ money($total) }}</div></div></div>
</div>
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small mb-1">From</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1">To</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset">Reset</button></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>Date</th><th>Clinic</th><th>Amount</th><th>How</th><th>Covers</th><th>Recorded by</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('platform.payments.index')), data: d => { d.from = $('#fFrom').val(); d.to = $('#fTo').val(); } },
    columns: [{ data: 'paid_on', searchable: false }, { data: 'clinic' }, { data: 'amount', searchable: false }, { data: 'mode', searchable: false, orderable: false },
        { data: 'months', searchable: false, orderable: false }, { data: 'by', searchable: false, orderable: false }],
    language: { emptyTable: 'No payments recorded yet.' }
});
$('#fFrom, #fTo').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fFrom, #fTo').val(''); table.ajax.reload(); });
</script>
@endpush
