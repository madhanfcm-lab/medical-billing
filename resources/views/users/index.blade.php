@extends('layouts.app')
@section('title', __('Users'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Users') }}</li>@endsection
@section('actions')<a href="{{ route('users.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New user') }}</a>@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="usersTable" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('E-mail') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Role') }}</th><th>{{ __('Branches') }}</th><th>{{ __('Staff record') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
<form id="toggleForm" method="POST" class="d-none">@csrf @method('PATCH')</form>
@endsection

@push('scripts')
<script>
$('#usersTable').DataTable({
    processing: true, serverSide: true, ajax: @json(route('users.index')),
    columns: [
        { data: 'name' }, { data: 'email' }, { data: 'phone', defaultContent: '—' },
        { data: 'role', orderable: false, searchable: false }, { data: 'branches', orderable: false, searchable: false }, { data: 'employee', orderable: false, searchable: false },
        { data: 'is_active', searchable: false },
        { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
    ],
    language: { emptyTable: 'No users found.' }
});

$(document).on('click', '.js-toggle', function () {
    const $b = $(this);
    confirmAction({ title: $b.data('title'), text: $b.data('text'), confirmText: 'Yes, continue' }).then(ok => {
        if (ok) $('#toggleForm').attr('action', $b.data('url')).trigger('submit');
    });
});
</script>
@endpush
