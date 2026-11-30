@extends('layouts.app')
@php $editing = $doctor->exists; @endphp
@section('title', $editing ? 'Edit doctor' : 'New doctor')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('doctors.index') }}">{{ __('Doctors') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('doctors.update', $doctor) : route('doctors.store') }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-6">@include('partials.field', ['name' => 'name', 'label' => __('Doctor name'), 'value' => $doctor->name, 'required' => true, 'maxlength' => 150])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'specialization', 'label' => __('Specialization'), 'value' => $doctor->specialization, 'maxlength' => 150, 'placeholder' => __('e.g. Orthodontist')])</div>
        <div class="col-md-6">@include('partials.select', ['name' => 'department_id', 'label' => __('Department'), 'options' => $departments->pluck('name', 'id'), 'value' => $doctor->department_id, 'placeholder' => __('— None —')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'value' => $doctor->phone, 'maxlength' => 10, 'pattern' => '[6-9][0-9]{9}', 'msg' => 'Enter a valid 10-digit mobile number.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'consultation_fee', 'label' => __('Consultation fee (₹)'), 'type' => 'number', 'value' => $doctor->consultation_fee ?? 0, 'required' => true, 'msg' => 'Enter a fee of 0 or more.'])</div>
        <div class="col-md-6">
            @include('partials.select', ['name' => 'user_id', 'label' => __('Linked login (optional)'), 'options' => $doctorUsers->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.$u->email]), 'value' => $doctor->user_id, 'placeholder' => __('— Not linked —')])
            <div class="form-text">{{ __('Link a user with the Doctor role so they only see their own patients.') }}</div>
        </div>
        @if ($enabledSpecialties->count() > 1)
            <div class="col-12">
                <input type="hidden" name="specialties_present" value="1">
                <div class="form-label">{{ __('Specialties this doctor practises') }}</div>
                <div class="d-flex flex-wrap gap-3">
                    @foreach ($enabledSpecialties as $sp)
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="specialties[]" id="sp-{{ $sp->value }}" value="{{ $sp->value }}" @checked(in_array($sp->value, (array) old('specialties', $doctorSpecialties), true))><label class="form-check-label" for="sp-{{ $sp->value }}">{{ $sp->label() }}</label></div>
                    @endforeach
                </div>
                <div class="form-text">{{ __('In a clinic with several specialties, this opens the right consultation for the doctor straight away. Leave all unticked to be asked each time.') }}</div>
            </div>
        @endif
        <div class="col-12">@include('partials.field', ['name' => 'qualifications', 'label' => __('Qualifications'), 'value' => $doctor->qualifications, 'maxlength' => 200, 'placeholder' => __('e.g. BDS, MDS (Endodontics)'), 'help' => __('Printed under the doctor\'s name on prescriptions.')])</div>
        <div class="col-12">@include('partials.active-switch', ['model' => $doctor])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('doctors.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary">{{ $editing ? __('Save changes') : __('Add doctor') }}</button>
    </div>
</form>
@endsection
@push('scripts')<script>$('#consultation_fee').attr({ min: 0, step: '0.01' });</script>@endpush
