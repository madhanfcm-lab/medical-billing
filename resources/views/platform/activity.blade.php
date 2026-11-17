@extends('layouts.app')
@section('title', __('Activity'))
@section('subtitle', __('Everything you have done to customers: limits, suspensions, passwords and payments.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Activity') }}</li>
@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('Clinic') }}</th><th>{{ __('What') }}</th><th>{{ __('Details') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']], ajax: @json(route('platform.activity.index')),
    columns: [{ data: 'created_at', searchable: false }, { data: 'who', orderable: true }, { data: 'clinic' }, { data: 'event', searchable: false }, { data: 'description' }],
    language: { emptyTable: 'Nothing recorded yet.' }
});
</script>
@endpush
