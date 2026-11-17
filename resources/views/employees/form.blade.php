@extends('layouts.app')
@php $editing = $employee->exists; @endphp
@section('title', $editing ? 'Edit employee' : 'New employee')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('employees.index') }}">{{ __('Employees') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('employees.update', $employee) : route('employees.store') }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-4">@include('partials.field', ['name' => 'employee_code', 'label' => __('Employee code'), 'value' => $employee->employee_code, 'required' => true, 'maxlength' => 30, 'pattern' => '[A-Za-z0-9][A-Za-z0-9\-_\/]*', 'msg' => 'Letters, numbers, - _ / only.'])</div>
        <div class="col-md-8">@include('partials.field', ['name' => 'name', 'label' => __('Full name'), 'value' => $employee->name, 'required' => true, 'maxlength' => 150])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'designation', 'label' => __('Role / designation'), 'value' => $employee->designation, 'maxlength' => 100, 'placeholder' => __('e.g. Receptionist, Dental assistant')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'value' => $employee->phone, 'maxlength' => 10, 'pattern' => '[6-9][0-9]{9}', 'msg' => 'Enter a valid 10-digit mobile number.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'joining_date', 'label' => __('Joining date'), 'type' => 'date', 'value' => $employee->joining_date?->format('Y-m-d'), 'required' => true, 'msg' => 'Enter a joining date (not in the future).'])</div>
        <div class="col-md-6 d-flex align-items-end">@include('partials.active-switch', ['model' => $employee])</div>
        <div class="col-12">
            <label for="user_id" class="form-label">{{ __('Login account') }} <span class="text-muted fw-normal">{{ __('(optional)') }}</span></label>
            <select name="user_id" id="user_id" class="form-select @error('user_id') is-invalid @enderror">
                <option value="">{{ __('No login: this person does not use the software') }}</option>
                @foreach ($loginUsers as $u)<option value="{{ $u->id }}" @selected((string) old('user_id', $employee->user_id) === (string) $u->id)>{{ $u->name }} · {{ $u->email }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('user_id') }}</div>
            <div class="form-text">{{ __('Link the person to their login (create it under Users first). Housekeeping and other staff who never sign in need no login.') }}</div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ $editing ? route('employees.show', $employee) : route('employees.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary px-4">{{ $editing ? __('Save changes') : __('Add employee') }}</button>
    </div>
</form>
@endsection
@push('scripts')<script>$('#joining_date').attr('max', todayYmd());</script>@endpush
