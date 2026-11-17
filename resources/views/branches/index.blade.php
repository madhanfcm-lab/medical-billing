@extends('layouts.app')
@section('title', __('Branches'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Branches') }}</li>@endsection
@section('actions')@if ($canAdd)<a href="{{ route('branches.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New branch') }}</a>@endif @endsection

@section('content')
@if ($limit !== null && $limit < 1000)
    <div class="alert {{ $canAdd ? 'alert-light border' : 'alert-warning' }} small d-flex align-items-center gap-2">
        <i class="bi bi-ticket-perforated"></i>
        <span>{{ __('Your plan includes') }} <strong>{{ $limit }}</strong> {{ __('active :v1;', ['v1' => \Illuminate\Support\Str::plural('branch', $limit)]) }} <strong>{{ $used }}</strong> {{ __('in use.') }}
            @unless ($canAdd) {{ __('To add another branch, contact us — or switch an unused branch off below.') }}@endunless</span>
    </div>
@endif
<div class="alert alert-light border small"><i class="bi bi-diagram-3 me-1"></i>
    {{ __('Each branch keeps its own visits, bills, payments, EMI plans, follow-ups, appointments and staff attendance. Patients, services, doctors and settings are shared by the whole hospital, so a patient registered at one branch can be seen at another. Staff switch branch from the top bar.') }}</div>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Branch') }}</th><th>{{ __('Address') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Staff') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, ajax: @json(route('branches.index')),
    columns: [{ data: 'name' }, { data: 'address', orderable: false }, { data: 'phone' }, { data: 'users_count', searchable: false }, { data: 'is_active', searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No branches yet.' }
});
</script>
@endpush
