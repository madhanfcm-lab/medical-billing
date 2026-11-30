@extends('layouts.app')
@section('title', __('Roles & access'))
@section('subtitle', __('Choose what each kind of staff member can do in this clinic. Changes apply to this clinic only. Admins always have full access.'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Setup') }}</li><li class="breadcrumb-item active">{{ __('Roles & access') }}</li>@endsection

@section('content')
<ul class="nav nav-pills mb-3 flex-wrap gap-1">
    @foreach ($roles as $key => $label)
        <li class="nav-item"><a class="nav-link @if ($key === $role) active @endif" href="{{ route('roles.index', ['role' => $key]) }}">{{ $label }}</a></li>
    @endforeach
</ul>

<form method="POST" action="{{ route('roles.update', $role) }}" id="role-form" novalidate data-loading-form>
    @csrf @method('PUT')
    <div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <strong>{{ $roles[$role] }}</strong>
            <span class="text-muted small">· {{ trans_choice(':count person has|:count people have', $users, ['count' => $users]) }} {{ __('this role in this clinic') }}</span>
            <div class="small {{ $changed ? 'text-warning-emphasis' : 'text-muted' }}">
                {{ $changed ? __(':v1 setting(s) differ from the standard.', ['v1' => $changed]) : __('Using the standard settings for this role.') }}
            </div>
        </div>
        <div class="d-flex gap-2">
            @if ($changed)<button type="button" class="btn btn-outline-secondary js-action" data-url="{{ route('roles.reset', $role) }}" data-method="DELETE" data-title="{{ __('Back to the standard setting?') }}" data-text="{{ __('Everything you changed for this role in this clinic is undone.') }}" data-confirm="{{ __('Yes, reset') }}">{{ __('Reset to standard') }}</button>@endif
            <button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>{{ __('Save access') }}</button>
        </div>
    </div></div>

    @foreach ($groups as $group => $permissions)
        <div class="card mb-3">
            <div class="card-header">{{ __($group) }}</div>
            <ul class="list-group list-group-flush">
            @foreach ($permissions as $key => $label)
                @php $adminOnlyPerm = in_array($key, $adminOnly, true); $on = in_array($key, $effective, true); $isDefault = in_array($key, $defaults, true); @endphp
                <li class="list-group-item d-flex gap-3 align-items-start">
                    <div class="form-check form-switch mb-0 pt-1">
                        <input class="form-check-input perm" type="checkbox" role="switch" id="p-{{ $key }}" name="permissions[]" value="{{ $key }}" data-needs="{{ $needs[$key] ?? '' }}" @checked($on) @disabled($adminOnlyPerm)>
                    </div>
                    <label for="p-{{ $key }}" class="flex-grow-1 mb-0">{{ __($label) }}
                        @if ($on !== $isDefault)<span class="badge bg-warning text-dark ms-1">{{ $on ? __('added for this clinic') : __('removed for this clinic') }}</span>@endif
                    </label>
                </li>
            @endforeach
            </ul>
        </div>
    @endforeach
    <div class="alert alert-light border small">{{ __('Not shown: managing logins, clinic settings, branches and API access. Those stay with the admin.') }}</div>
    <div class="d-flex justify-content-end mb-4"><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>{{ __('Save access') }}</button></div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    var boxes = document.querySelectorAll('.perm');
    function byKey(k) { return document.getElementById('p-' + k); }
    boxes.forEach(function (b) {
        b.addEventListener('change', function () {
            if (b.checked && b.dataset.needs) { var n = byKey(b.dataset.needs); if (n && !n.disabled) { n.checked = true; } }
            if (!b.checked) { boxes.forEach(function (o) { if (o.dataset.needs === b.value) { o.checked = false; } }); }
        });
    });
})();
</script>
@endpush
