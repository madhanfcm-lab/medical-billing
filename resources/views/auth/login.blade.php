@extends('layouts.guest')

@section('content')
<div class="mb-4">
    <h1 class="h3 fw-bold mb-1" style="letter-spacing:-.02em">{{ __('Welcome back') }}</h1>
    <p class="text-muted mb-0">{!! __('Sign in to open today\'s desk.') !!}</p>
</div>
<form method="POST" action="{{ route('login') }}" class="needs-validation" novalidate data-loading-form>
    @csrf
    <div class="mb-3">
        @include('partials.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'required' => true, 'autocomplete' => 'username', 'msg' => 'Enter a valid email address.', 'placeholder' => __('you@clinic.com')])
    </div>
    <div class="mb-3">
        @include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password', 'placeholder' => '••••••••'])
    </div>
    <div class="form-check mb-4">
        <input class="form-check-input" type="checkbox" name="remember" id="remember">
        <label class="form-check-label" for="remember">{{ __('Keep me signed in on this computer') }}</label>
    </div>
    <button type="submit" class="btn btn-primary btn-lg w-100">{{ __('Sign in') }}</button>
</form>
@if (config('clinic.allow_signup'))
    <div class="text-center mt-4 small text-muted">{{ __('New here?') }} <a href="{{ route('register-clinic') }}" class="fw-semibold">{{ __('Start your clinic') }}</a></div>
@endif
@endsection
