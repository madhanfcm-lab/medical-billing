@extends('layouts.app')
@section('title', __('Patients'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Patients') }}</li>@endsection
@section('actions')
    @can('patients.manage')<a href="{{ route('patients.create') }}" data-modal-form class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>{{ __('Register patient') }}</a>@endcan
@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('UHID') }}</th><th>{{ __('Name') }}</th><th>{{ __('Age') }}</th><th>{{ __('Gender') }}</th><th>{{ __('Phone') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, ajax: @json(route('patients.index')), order: [[0, 'desc']],
    columns: [
        { data: 'uhid' }, { data: 'name' }, { data: 'age', searchable: false },
        { data: 'gender', searchable: false }, { data: 'phone' },
        { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
    ],
    language: { emptyTable: 'No patients registered yet.', searchPlaceholder: 'Name, phone or UHID' }
});
</script>
@endpush
