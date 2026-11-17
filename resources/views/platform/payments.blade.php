@extends('layouts.app')
@section('title', __('Payments received'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Payments received') }}</li>
@endsection

@section('content')
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4"><div class="card mini-stat h-100"><div class="stat-label">{{ __('This month') }}</div><div class="v text-success">{{ money($month) }}</div></div></div>
    <div class="col-6 col-md-4"><div class="card mini-stat h-100"><div class="stat-label">{{ __('All time') }}</div><div class="v">{{ money($total) }}</div></div></div>
</div>
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('From') }}</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('To') }}</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset">{{ __('Reset') }}</button></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Clinic') }}</th><th>{{ __('Amount') }}</th><th>{{ __('How') }}</th><th>{{ __('Covers') }}</th><th>{{ __('Recorded by') }}</th></tr></thead>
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
