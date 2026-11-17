@extends('layouts.app')
@section('title', __('Suppliers'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Suppliers') }}</li>@endsection
@section('actions')<a href="{{ route('inventory.suppliers.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New supplier') }}</a>@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Purchases') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, ajax: @json(route('inventory.suppliers.index')),
    columns: [{ data: 'name' }, { data: 'contact_person' }, { data: 'phone' }, { data: 'purchases_count', searchable: false }, { data: 'is_active', searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No suppliers yet. Add the companies you buy from.' }
});
</script>
@endpush
