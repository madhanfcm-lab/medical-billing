@extends('portal.layout')
@section('title', __('Password'))
@section('content')
<h1 class="portal-h">{{ $account->must_change_password ? __('Choose your own password') : __('Change password') }}</h1>
<div class="form-card" style="max-width:520px">
    <form method="POST" action="{{ route('portal.password.update') }}" novalidate>
        @csrf @method('PUT')
        <div class="fgrid one">
            <div class="field"><label for="current_password">{{ $account->must_change_password ? __('Password the clinic gave you') : __('Current password') }}</label><input class="input @error('current_password') err @enderror" id="current_password" name="current_password" type="password" autocomplete="current-password" required>@error('current_password')<div class="err-msg">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="password">{{ __('New password') }}</label><input class="input @error('password') err @enderror" id="password" name="password" type="password" autocomplete="new-password" required><div style="font-size:.8rem;color:var(--muted)">{{ __('At least 8 characters, with letters and numbers.') }}</div>@error('password')<div class="err-msg">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="password_confirmation">{{ __('Repeat new password') }}</label><input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
        </div>
        <button class="btn btn-gold" style="margin-top:22px">{{ __('Save password') }}</button>
    </form>
</div>
@endsection
