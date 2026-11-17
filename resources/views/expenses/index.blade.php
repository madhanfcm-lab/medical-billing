@extends('layouts.app')
@section('title', 'Expenses')
@section('breadcrumbs')<li class="breadcrumb-item active">Expenses</li>@endsection
@section('actions')
    @can('expenses.manage')
        <a href="{{ route('expenses.recurring.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-repeat me-1"></i>Recurring</a>
        <a href="{{ route('expenses.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New expense</a>
    @endcan
@endsection

@section('content')
@if ($pendingApproval > 0)
    <div class="alert alert-warning py-2 small"><i class="bi bi-hourglass-split me-1"></i>{{ $pendingApproval }} expense(s) are waiting for approval.
        <a href="#" class="alert-link" id="expShowPending">Show them</a></div>
@endif
<div class="alert alert-light border small"><i class="bi bi-info-circle me-1"></i>Only <strong>approved</strong> expenses count in reports and the profit &amp; loss. Drafts, submitted and rejected entries are listed here but excluded from those totals.</div>

<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fStatus">Status</label>
        <select id="fStatus" class="form-select form-select-sm"><option value="">All statuses</option>
            @foreach ($statuses as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="fCategory">Category</label>
        <select id="fCategory" class="form-select form-select-sm"><option value="">All categories</option>
            @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fFrom">From</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="fTo">To</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset">Reset</button></div>
    <div class="col text-end small">
        <div><span class="text-muted">Listed (all statuses)</span> <strong id="expTotal">—</strong></div>
        <div><span class="text-muted">of which approved</span> <strong id="expApproved" class="text-success">—</strong></div>
    </div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>Date</th><th>Category</th><th>Payee / reference</th><th>Branch</th><th class="text-end">Amount</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('expenses.index')), data: d => { d.status = $('#fStatus').val(); d.category_id = $('#fCategory').val(); d.from = $('#fFrom').val(); d.to = $('#fTo').val(); } },
    columns: [
        { data: 'expense_date', searchable: false }, { data: 'category' }, { data: 'payee_ref' }, { data: 'branch', searchable: false },
        { data: 'amount', searchable: false, className: 'text-end' }, { data: 'status', searchable: false, orderable: false },
        { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
    ],
    language: { emptyTable: 'No expenses recorded for these filters.', searchPlaceholder: 'Payee, reference or note' }
}).on('xhr.dt', (e, s, json) => { if (json) { $('#expTotal').text(json.total || '—'); $('#expApproved').text(json.approved_total || '—'); } });
$('#fStatus, #fCategory, #fFrom, #fTo').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fStatus, #fCategory, #fFrom, #fTo').val(''); table.ajax.reload(); });
$('#expShowPending').on('click', e => { e.preventDefault(); $('#fStatus').val('submitted').trigger('change'); });
</script>
@endpush
