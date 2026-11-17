@extends('layouts.app')
@section('title', __('Audit log'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Audit log') }}</li>@endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('From') }}</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('To') }}</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small mb-1">{{ __('Record type') }}</label>
        <select id="fType" class="form-select form-select-sm"><option value="">{{ __('All') }}</option>@foreach ($types as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small mb-1">{{ __('Event') }}</label>
        <select id="fEvent" class="form-select form-select-sm"><option value="">{{ __('All') }}</option>@foreach ($events as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small mb-1">{{ __('User') }}</label>
        <select id="fUser" class="form-select form-select-sm"><option value="">{{ __('Everyone') }}</option>@foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset">{{ __('Reset') }}</button></div>
</div></div>
<div class="card"><div class="card-body">
    <p class="small text-muted mb-3"><i class="bi bi-info-circle me-1"></i>{{ __('Every change to invoices, payments, EMI plans, attendance and salary entries is recorded here with who made it and the before / after values. Entries cannot be edited or deleted.') }}</p>
    <table id="dt" class="table table-hover align-top w-100">
        <thead><tr><th>{{ __('When') }}</th><th>{{ __('User') }}</th><th>{{ __('Event') }}</th><th>{{ __('Record') }}</th><th>{{ __('Changes') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('audit.index')), data: d => { d.from = $('#fFrom').val(); d.to = $('#fTo').val(); d.type = $('#fType').val(); d.event = $('#fEvent').val(); d.user_id = $('#fUser').val(); } },
    columns: [
        { data: 'created_at', searchable: false }, { data: 'user' }, { data: 'event', searchable: false }, { data: 'record' },
        { data: 'changes', orderable: false, searchable: false },
    ],
    language: { emptyTable: 'No activity recorded yet.', searchPlaceholder: 'User or record number' }
});
$('#fFrom, #fTo, #fType, #fEvent, #fUser').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fFrom, #fTo, #fType, #fEvent, #fUser').val(''); table.ajax.reload(); });
</script>
@endpush
