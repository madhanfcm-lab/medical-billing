@extends('layouts.app')
@section('title', __('New treatment plan'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('patients.show', $patient) }}">{{ $patient->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('dental.show', $patient) }}">{{ __('Dental') }}</a></li>
    <li class="breadcrumb-item active">{{ __('New plan') }}</li>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<form method="POST" action="{{ route('dental.plans.store', $patient) }}" novalidate id="dentalPlanForm" data-dental-form>
    @csrf
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-6">@include('partials.field', ['name' => 'title', 'label' => __('Plan title'), 'value' => '', 'required' => true, 'maxlength' => 150, 'placeholder' => __('e.g. Upper right restoration')])</div>
        <div class="col-md-6"><label class="form-label" for="plan-doctor">{{ __('Responsible doctor') }}</label>
            <select name="doctor_id" id="plan-doctor" class="form-select @error('doctor_id') is-invalid @enderror"><option value="">{{ __('Not set') }}</option>
                @foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((string) old('doctor_id', $plan->doctor_id) === (string) $d->id)>{{ $d->name }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label" for="plan-diagnosis">{{ __('Diagnosis') }}</label><textarea name="diagnosis" id="plan-diagnosis" rows="2" maxlength="2000" class="form-control">{{ old('diagnosis') }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="plan-notes">{{ __('Notes') }}</label><textarea name="notes" id="plan-notes" rows="2" maxlength="2000" class="form-control">{{ old('notes') }}</textarea></div>
        <div class="col-md-3">@include('partials.field', ['name' => 'start_date', 'label' => __('Start date'), 'type' => 'date', 'value' => ''])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'target_date', 'label' => __('Target completion'), 'type' => 'date', 'value' => '', 'help' => __('Plans can run over several visits.')])</div>
    </div></div>

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">{{ __('Procedures') }}</h2>
        <button type="button" class="btn btn-sm btn-outline-primary" id="dentalAddRow"><i class="bi bi-plus-lg me-1"></i>{{ __('Add procedure') }}</button>
    </div>
    <div id="dentalRows">
        @php $rows = old('items') !== null ? array_keys(old('items')) : [0]; @endphp
        @foreach ($rows as $n => $key)
            <div class="card mb-2 dental-row"><div class="card-body">
                <div class="d-flex justify-content-between mb-2"><strong class="small text-muted dental-row-no">{{ __('Procedure :v1', ['v1' => $loop->iteration]) }}</strong>
                    <button type="button" class="btn btn-sm btn-link text-danger p-0 dental-row-remove" @if ($loop->count === 1) hidden @endif><i class="bi bi-x-lg"></i> {{ __('Remove') }}</button></div>
                @include('dental._item_fields', ['prefix' => 'items['.$key.']', 'item' => null, 'uid' => 'r'.$key, 'teethDefault' => $loop->first ? $prefillTeeth : []])
            </div></div>
        @endforeach
    </div>
    <template id="dentalRowTpl">
        <div class="card mb-2 dental-row"><div class="card-body">
            <div class="d-flex justify-content-between mb-2"><strong class="small text-muted dental-row-no"></strong>
                <button type="button" class="btn btn-sm btn-link text-danger p-0 dental-row-remove"><i class="bi bi-x-lg"></i> {{ __('Remove') }}</button></div>
            @include('dental._item_fields', ['prefix' => 'items[__i__]', 'item' => null, 'uid' => '__i__', 'teethDefault' => []])
        </div></div>
    </template>

    <div class="d-flex gap-2 mt-3">
        <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Create plan') }}</button>
        <a href="{{ route('dental.show', $patient) }}" class="btn btn-light">{{ __('Cancel') }}</a>
    </div>
</form>
@include('dental._picker_modal')
@endsection
