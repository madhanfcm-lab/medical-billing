@extends('layouts.app')
@section('title', __('Services'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Services') }}</li>@endsection
@section('actions')<a href="{{ route('services.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New service') }}</a>@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Category') }}</th><th>{{ __('Default price') }}</th><th>{{ __('GST') }}</th><th>{{ __('HSN/SAC') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, ajax: @json(route('services.index')),
    columns: [{ data: 'name' }, { data: 'category' }, { data: 'default_price' }, { data: 'gst_percent', searchable: false }, { data: 'hsn_sac' }, { data: 'is_active', searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No services yet. Add consultation and treatment items.' }
});
</script>
@endpush
