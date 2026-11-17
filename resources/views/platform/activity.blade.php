@extends('layouts.app')
@section('title', 'Activity')
@section('subtitle', 'Everything you have done to customers: limits, suspensions, passwords and payments.')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">Customers</a></li>
    <li class="breadcrumb-item active">Activity</li>
@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>When</th><th>Who</th><th>Clinic</th><th>What</th><th>Details</th></tr></thead>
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
