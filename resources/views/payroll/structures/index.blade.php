@extends('layouts.app')
@section('title', 'Salary structures')
@section('subtitle', 'Basic salary, allowances and deductions for each employee.')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('payroll.index') }}">Payroll</a></li>
    <li class="breadcrumb-item active">Salary structures</li>
@endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1" for="fState">Show</label>
        <select id="fState" class="form-select form-select-sm"><option value="">All active employees</option><option value="missing">Without a salary structure</option></select></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>Code</th><th>Employee</th><th>Basic salary</th><th>Effective from</th><th class="text-end">Actions</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[1, 'asc']],
    ajax: { url: @json(route('payroll.structures.index')), data: d => { d.state = $('#fState').val(); } },
    columns: [
        { data: 'employee_code' }, { data: 'name' }, { data: 'basic', orderable: false, searchable: false }, { data: 'effective', orderable: false, searchable: false },
        { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
    ],
    language: { emptyTable: 'No employees to show.', searchPlaceholder: 'Name or code' }
});
$('#fState').on('change', () => table.ajax.reload());
</script>
@endpush
