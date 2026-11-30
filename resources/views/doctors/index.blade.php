@extends('layouts.app')
@section('title', __('Doctors'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Doctors') }}</li>@endsection
@section('actions')<a href="{{ route('doctors.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New doctor') }}</a>@endsection

@section('content')
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Specialization') }}</th><th>{{ __('Department') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Fee') }}</th><th>{{ __('Login') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>

@can('users.manage')
<div class="modal fade" id="loginModal" tabindex="-1" aria-labelledby="loginTitle" aria-hidden="true"><div class="modal-dialog"><form method="post" id="loginForm" class="modal-content" novalidate data-loading-form>
    @csrf
    <div class="modal-header"><h2 class="modal-title h5" id="loginTitle">{{ __('Give login') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body">
        @if ($errors->any() && old('_doctor_login'))<div class="alert alert-danger"><ul class="mb-0">@foreach (array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        <input type="hidden" name="_doctor_login" value="1">
        <p class="small text-muted">{{ __('The doctor can then sign in and see only their own patients, consult and prescribe. Nothing about the doctor\'s earlier visits changes.') }}</p>
        @if ($freeUsers->isNotEmpty())
        <div class="btn-group w-100 mb-3" role="group" aria-label="{{ __('How') }}">
            <input type="radio" class="btn-check" name="mode" id="mode-create" value="create" @checked(old('mode', 'create') === 'create')><label class="btn btn-outline-primary" for="mode-create">{{ __('Create a new login') }}</label>
            <input type="radio" class="btn-check" name="mode" id="mode-link" value="link" @checked(old('mode') === 'link')><label class="btn btn-outline-primary" for="mode-link">{{ __('Use an existing user') }}</label>
        </div>
        @else
        <input type="hidden" name="mode" value="create">
        @endif
        <div id="pane-create" class="row g-3">
            <div class="col-12"><label class="form-label" for="dl-email">{{ __('Sign-in e-mail') }} <span class="text-danger">*</span></label><input id="dl-email" type="email" name="email" class="form-control" value="{{ old('email') }}" autocomplete="off"></div>
            <div class="col-md-6"><label class="form-label" for="dl-pw">{{ __('Password') }} <span class="text-danger">*</span></label><input id="dl-pw" type="password" name="password" class="form-control" autocomplete="new-password"></div>
            <div class="col-md-6"><label class="form-label" for="dl-pw2">{{ __('Confirm password') }}</label><input id="dl-pw2" type="password" name="password_confirmation" class="form-control" autocomplete="new-password"></div>
            <div class="col-12"><div class="form-label">{{ __('Branches this doctor works in') }}</div>
                @foreach ($branches as $br)<div class="form-check"><input class="form-check-input" type="checkbox" name="branches[]" id="dl-b{{ $br->id }}" value="{{ $br->id }}" @checked(in_array($br->id, (array) old('branches', [$currentBranchId])))><label class="form-check-label" for="dl-b{{ $br->id }}">{{ $br->name }}</label></div>@endforeach</div>
        </div>
        @if ($freeUsers->isNotEmpty())
        <div id="pane-link" class="d-none"><label class="form-label" for="dl-user">{{ __('User with the Doctor role') }}</label>
            <select id="dl-user" name="user_id" class="form-select" disabled><option value="">—</option>@foreach ($freeUsers as $fu)<option value="{{ $fu->id }}" @selected((int) old('user_id') === $fu->id)>{{ $fu->name }} — {{ $fu->email }}</option>@endforeach</select></div>
        @endif
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Save') }}</button></div>
</form></div></div>
@endcan
@endsection

@push('scripts')
<script>
$('#dt').DataTable({
    processing: true, serverSide: true, ajax: @json(route('doctors.index')),
    columns: [{ data: 'name' }, { data: 'specialization', defaultContent: '—' }, { data: 'department', orderable: false, searchable: false }, { data: 'phone', defaultContent: '—' }, { data: 'consultation_fee', searchable: false }, { data: 'login', orderable: false, searchable: false }, { data: 'is_active', searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No doctors yet. Add your first doctor.' }
});

$(document).on('click', '[data-doctor-login]', function () {
    var f = document.getElementById('loginForm');
    f.setAttribute('action', @json(url('/doctors')) + '/' + this.dataset.doctorLogin + '/login');
    document.getElementById('loginTitle').textContent = @json(__('Give login')) + ' · ' + this.dataset.doctorName;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('loginModal')).show();
});
(function () {
    var create = document.getElementById('pane-create'), link = document.getElementById('pane-link'), user = document.getElementById('dl-user');
    if (!link) { return; }
    function sync() {
        var isLink = document.getElementById('mode-link').checked;
        create.classList.toggle('d-none', isLink); link.classList.toggle('d-none', !isLink); user.disabled = !isLink;
        create.querySelectorAll('input').forEach(function (i) { if (i.name !== 'branches[]') { i.disabled = isLink; } });
    }
    document.querySelectorAll('input[name=mode]').forEach(function (r) { r.addEventListener('change', sync); }); sync();
})();
</script>
@endpush
