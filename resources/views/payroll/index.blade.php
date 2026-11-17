@extends('layouts.app')
@section('title', __('Payroll'))
@section('subtitle', __('Monthly salary runs: generate, review, approve, then record each payment.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Payroll') }}</li>@endsection
@section('actions')
    <a href="{{ route('payroll.structures.index') }}" class="btn btn-outline-secondary"><i class="bi bi-sliders me-1"></i>{{ __('Salary structures') }}</a>
    @can('payroll.manage')<a href="{{ route('payroll.runs.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('Generate payroll') }}</a>@endcan
@endsection

@section('content')
@include('payroll.partials.errors')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="fMonth">{{ __('Salary month') }}</label><input type="month" id="fMonth" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="fStatus">{{ __('Status') }}</label>
        <select id="fStatus" class="form-select form-select-sm"><option value="">{{ __('All') }}</option>@foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach</select></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset">{{ __('Reset') }}</button></div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Employees') }}</th><th class="text-end">{{ __('Gross') }}</th><th class="text-end">{{ __('Deductions') }}</th><th class="text-end">{{ __('Net pay') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('payroll.index')), data: d => { d.month = $('#fMonth').val(); d.status = $('#fStatus').val(); } },
    columns: [
        { data: 'period_month' }, { data: 'branch', orderable: false, searchable: false }, { data: 'employee_count', searchable: false },
        { data: 'total_gross', searchable: false, className: 'text-end' }, { data: 'total_deductions', searchable: false, className: 'text-end' },
        { data: 'total_net', searchable: false, className: 'text-end' }, { data: 'status', searchable: false },
        { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
    ],
    language: { emptyTable: 'No payroll generated yet. Set salary structures, then generate your first month.', searchPlaceholder: 'Run number' }
});
$('#fMonth, #fStatus').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fMonth, #fStatus').val(''); table.ajax.reload(); });
</script>
@endpush
