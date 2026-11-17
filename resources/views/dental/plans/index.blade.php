@extends('layouts.app')
@section('title', __('Dental treatment plans'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Dental plans') }}</li>@endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1" for="fStatus">{{ __('Status') }}</label>
        <select id="fStatus" class="form-select form-select-sm"><option value="">{{ __('All') }}</option>@foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach</select></div>
    @if ($doctors->isNotEmpty())
    <div class="col-md-3"><label class="form-label small mb-1" for="fDoctor">{{ __('Doctor') }}</label>
        <select id="fDoctor" class="form-select form-select-sm"><option value="">{{ __('All doctors') }}</option>@foreach ($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
    @endif
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset">{{ __('Reset') }}</button></div>
    <div class="col text-muted small text-md-end">{!! __('Start a new plan from a patient\'s dental page.') !!}</div>
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Patient') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Doctor') }}</th><th>{{ __('Status') }}</th><th>{{ __('Progress') }}</th><th class="text-end">{{ __('Total') }}</th><th>{{ __('Target') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[1, 'asc']],
    ajax: { url: @json(route('dental.plans.index')), data: d => { d.status = $('#fStatus').val(); d.doctor_id = $('#fDoctor').val(); } },
    columns: [
        { data: 'patient' }, { data: 'title' }, { data: 'doctor', orderable: true, searchable: false },
        { data: 'status', searchable: false }, { data: 'progress', orderable: false, searchable: false },
        { data: 'total', orderable: false, searchable: false, className: 'text-end' }, { data: 'target_date', searchable: false },
        { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
    ],
    language: { emptyTable: 'No treatment plans yet.', searchPlaceholder: 'Patient or plan' }
});
$('#fStatus, #fDoctor').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fStatus, #fDoctor').val(''); table.ajax.reload(); });
</script>
@endpush
