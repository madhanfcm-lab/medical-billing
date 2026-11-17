@extends('layouts.app')
@section('title', 'Suppliers')
@section('breadcrumbs')<li class="breadcrumb-item">Inventory</li><li class="breadcrumb-item active">Suppliers</li>@endsection
@section('actions')<a href="{{ route('inventory.suppliers.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New supplier</a>@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>Name</th><th>Contact</th><th>Phone</th><th>Purchases</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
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
