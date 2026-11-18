@extends('layouts.app')
@section('title', __('New customer'))
@section('subtitle', __('Creates the clinic, its first branch and its admin login. You will get the login details to send them.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ route('platform.organizations.store') }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf
    <div class="card-body row g-3">
        <div class="col-12">@include('partials.field', ['name' => 'clinic_name', 'label' => __('Clinic / hospital name'), 'required' => true, 'maxlength' => 150])</div>
        <div class="col-12">@include('partials.select', ['name' => 'specialty', 'label' => __('Main specialty'), 'options' => $specialties, 'placeholder' => __('Decide later'), 'msg' => ' ', 'help' => __('Leave on "Decide later" to keep everything available until you choose.')])</div>
        <div class="col-12"><hr class="my-1"><div class="fw-semibold">{{ __('Their admin login') }}</div></div>
        <div class="col-md-6">@include('partials.field', ['name' => 'admin_name', 'label' => __('Admin name'), 'required' => true])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'email', 'label' => __('E-mail (their login)'), 'type' => 'email', 'required' => true, 'autocomplete' => 'off'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'phone', 'label' => __('Mobile'), 'maxlength' => 10, 'pattern' => '[6-9][0-9]{9}', 'msg' => 'Enter a valid 10-digit mobile number.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password', 'help' => __('Leave blank to generate one. You will see it once, on the next page.')])</div>
        @if (config('clinic.base_domain'))
        <div class="col-12">@include('partials.field', ['name' => 'subdomain', 'label' => __('Web address'), 'maxlength' => 40, 'placeholder' => __('leave blank to make one from the name'), 'help' => '.'.config('clinic.base_domain').' goes after this. Lowercase letters, numbers and dashes.'])</div>
        @endif
        <div class="col-12"><hr class="my-1"><div class="fw-semibold">{{ __('Plan') }}</div></div>
        <div class="col-md-6">@include('partials.field', ['name' => 'max_branches', 'label' => __('Branches they pay for'), 'type' => 'number', 'value' => $defaultLimit, 'required' => true])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'trial_days', 'label' => __('Free trial (days)'), 'type' => 'number', 'value' => $defaultTrial, 'help' => __('0 for none. Shown for information; it does not switch them off by itself yet.')])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('platform.organizations.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary px-4">{{ __('Create customer') }}</button>
    </div>
</form>
@endsection
