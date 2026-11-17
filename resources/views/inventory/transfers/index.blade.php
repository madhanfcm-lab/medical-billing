@extends('layouts.app')
@section('title', __('Stock transfers'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Transfers') }}</li>@endsection
@section('actions')@can('inventory.manage')<a href="{{ route('inventory.transfers.create') }}" class="btn btn-primary"><i class="bi bi-arrow-left-right me-1"></i>{{ __('New transfer') }}</a>@endcan @endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('Items') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, order: [[1, 'desc']], ajax: @json(route('inventory.transfers.index')),
    columns: [{ data: 'transfer_number' }, { data: 'transfer_date', searchable: false }, { data: 'from', name: 'from' }, { data: 'to', name: 'to' }, { data: 'items_count', searchable: false }],
    language: { emptyTable: 'No transfers yet. Move stock between your branches from "New transfer".', searchPlaceholder: 'Number or branch' }
});
</script>
@endpush
