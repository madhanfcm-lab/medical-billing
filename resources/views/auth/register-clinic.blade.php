@extends('layouts.guest')
@section('title', __('Start your clinic'))

@section('content')
<h1 class="h4 fw-bold mb-1">{{ __('Start your clinic') }}</h1>
<p class="text-muted mb-4">{{ __('Create your account in a minute. You get your own patients, billing and staff, separate from everyone else.') }}</p>

<form method="POST" action="{{ route('register-clinic.store') }}" novalidate data-loading-form>
    @csrf
    <div class="mb-3">@include('partials.field', ['name' => 'clinic_name', 'label' => __('Clinic / hospital name'), 'required' => true, 'maxlength' => 150, 'autocomplete' => 'organization'])</div>
    <div class="mb-3">@include('partials.field', ['name' => 'name', 'label' => __('Your name'), 'required' => true, 'autocomplete' => 'name'])</div>
    <div class="row g-3 mb-3">
        <div class="col-md-7">@include('partials.field', ['name' => 'email', 'label' => __('E-mail (your login)'), 'type' => 'email', 'required' => true, 'autocomplete' => 'email'])</div>
        <div class="col-md-5">@include('partials.field', ['name' => 'phone', 'label' => __('Mobile'), 'maxlength' => 10, 'pattern' => '[6-9][0-9]{9}', 'msg' => 'Enter a valid 10-digit mobile number.'])</div>
    </div>
    <div class="row g-3 mb-4">
        <div class="col-md-6">@include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'help' => __('At least 8 characters.')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'password_confirmation', 'label' => __('Confirm password'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'])</div>
    </div>
    <button class="btn btn-primary w-100 btn-lg">{{ __('Create my clinic') }}</button>
    <div class="text-center mt-3 small">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></div>
</form>
@endsection
