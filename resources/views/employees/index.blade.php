@extends('layouts.app')
@section('title', __('Employees'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Employees') }}</li>@endsection
@section('actions')<a href="{{ route('employees.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New employee') }}</a>@endsection

@section('content')
@if ($unlinkedLogins > 0)
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-people me-1"></i><strong>{{ __(':v1 :v2 can log in but :v3 not on this list.', ['v1' => $unlinkedLogins, 'v2' => \Illuminate\Support\Str::plural('person', $unlinkedLogins), 'v3' => $unlinkedLogins === 1 ? 'is' : 'are']) }}</strong>
            {{ __('Staff who log in usually belong here too, so attendance and salary can be recorded for them.') }}</span>
        <button class="btn btn-sm btn-primary js-action" data-url="{{ route('employees.sync-logins') }}" data-method="POST"
                data-title="Add {{ $unlinkedLogins }} {{ \Illuminate\Support\Str::plural('login', $unlinkedLogins) }} to Employees?"
                data-text="Each gets an employee code and their login role as designation. You can edit them afterwards." data-confirm="Yes, add them">{{ __('Add them to Employees') }}</button>
    </div>
@endif
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Designation') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Login') }}</th><th>{{ __('Joined') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, ajax: @json(route('employees.index')),
    columns: [
        { data: 'employee_code' }, { data: 'name' }, { data: 'designation' }, { data: 'phone' }, { data: 'login', orderable: false, searchable: false },
        { data: 'joining_date', searchable: false }, { data: 'is_active', searchable: false },
        { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
    ],
    language: { emptyTable: 'No employees yet. Add your first employee.' }
});
</script>
@endpush
