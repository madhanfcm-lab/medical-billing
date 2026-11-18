@extends('layouts.app')
@section('title', __('Set up this clinic'))
@section('subtitle', __('This is the empty starter clinic created by the installation. Fill it in to make it a real customer.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Set up') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ route('platform.organizations.setup.store', $organization) }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf
    <div class="card-body row g-3">
        <div class="col-md-8">@include('partials.field', ['name' => 'clinic_name', 'label' => __('Clinic / hospital name'), 'required' => true, 'maxlength' => 150])</div>
        <div class="col-md-4">@include('partials.select', ['name' => 'specialty', 'label' => __('Main specialty'), 'options' => $specialties, 'required' => true])</div>
        <div class="col-12"><hr class="my-1"><div class="fw-semibold">{{ __('First branch') }}</div></div>
        <div class="col-md-6">@include('partials.field', ['name' => 'branch_name', 'label' => __('Branch name'), 'value' => 'Main Branch', 'required' => true, 'maxlength' => 120])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'branch_phone', 'label' => __('Branch phone'), 'maxlength' => 20])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'branch_email', 'label' => __('Branch e-mail'), 'type' => 'email', 'maxlength' => 150])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'branch_address', 'label' => __('Branch address'), 'maxlength' => 500])</div>
        <div class="col-12"><hr class="my-1"><div class="fw-semibold">{{ __('Their admin login') }}</div></div>
        <div class="col-md-6">@include('partials.field', ['name' => 'admin_name', 'label' => __('Admin name'), 'required' => true])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'email', 'label' => __('E-mail (their login)'), 'type' => 'email', 'required' => true, 'autocomplete' => 'off'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'phone', 'label' => __('Mobile'), 'maxlength' => 10, 'pattern' => '[6-9][0-9]{9}', 'msg' => 'Enter a valid 10-digit mobile number.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password', 'help' => __('Leave blank to generate one. You will see it once, on the next page.')])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('platform.organizations.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary px-4">{{ __('Set up this clinic') }}</button>
    </div>
</form>
@endsection
