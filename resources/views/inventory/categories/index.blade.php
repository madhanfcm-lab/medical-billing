@extends('layouts.app')
@section('title', __('Item categories'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Categories') }}</li>@endsection
@section('actions')<a href="{{ route('inventory.categories.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New category') }}</a>@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Description') }}</th><th>{{ __('Items') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, ajax: @json(route('inventory.categories.index')),
    columns: [{ data: 'name' }, { data: 'description' }, { data: 'items_count', searchable: false }, { data: 'is_active', searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No categories yet. Group items as Dental materials, Disposables, Instruments…' }
});
</script>
@endpush
