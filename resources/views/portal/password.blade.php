@extends('portal.layout')
@section('title', 'Password')
@section('content')
<h1 class="portal-h">{{ $account->must_change_password ? 'Choose your own password' : 'Change password' }}</h1>
<div class="form-card" style="max-width:520px">
    <form method="POST" action="{{ route('portal.password.update') }}" novalidate>
        @csrf @method('PUT')
        <div class="fgrid one">
            <div class="field"><label for="current_password">{{ $account->must_change_password ? 'Password the clinic gave you' : 'Current password' }}</label><input class="input @error('current_password') err @enderror" id="current_password" name="current_password" type="password" autocomplete="current-password" required>@error('current_password')<div class="err-msg">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="password">New password</label><input class="input @error('password') err @enderror" id="password" name="password" type="password" autocomplete="new-password" required><div style="font-size:.8rem;color:var(--muted)">At least 8 characters, with letters and numbers.</div>@error('password')<div class="err-msg">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="password_confirmation">Repeat new password</label><input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
        </div>
        <button class="btn btn-gold" style="margin-top:22px">Save password</button>
    </form>
</div>
@endsection
