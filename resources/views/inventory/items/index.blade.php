@extends('layouts.app')
@section('title', __('Inventory items'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Items') }}</li>@endsection
@section('actions')@can('inventory.manage')<a href="{{ route('inventory.items.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New item') }}</a>@endcan @endsection

@section('content')
<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1" for="fCategory">{{ __('Category') }}</label>
        <select id="fCategory" class="form-select form-select-sm"><option value="">{{ __('All categories') }}</option>
            @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small mb-1" for="fStatus">{{ __('Show') }}</label>
        <select id="fStatus" class="form-select form-select-sm"><option value="">{{ __('All items') }}</option><option value="active">{{ __('Active only') }}</option><option value="low">{{ __('Low stock only') }}</option><option value="inactive">{{ __('Inactive only') }}</option></select></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset" type="button">{{ __('Reset') }}</button></div>
    @if ($multi)<div class="col text-end small text-muted">{{ __('Stock shown is the total of the branches you can see.') }}</div>@endif
</div></div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Item') }}</th><th>{{ __('Category') }}</th><th>{{ __('In stock') }}</th><th>{{ __('Minimum') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[1, 'asc']],
    ajax: { url: @json(route('inventory.items.index')), data: d => { d.category_id = $('#fCategory').val(); d.status = $('#fStatus').val(); } },
    columns: [{ data: 'sku' }, { data: 'name' }, { data: 'category', name: 'category' }, { data: 'stock', name: 'stock', searchable: false },
        { data: 'min_stock', searchable: false }, { data: 'is_active', searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No items yet. Add your first supply or consumable.', searchPlaceholder: 'Code, name or category' }
});
$('#fCategory, #fStatus').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fCategory, #fStatus').val(''); table.ajax.reload(); });
</script>
@endpush
