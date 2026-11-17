@extends('layouts.app')
@section('title', __('Edit follow-up'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('follow-ups.index') }}">{{ __('Follow-ups') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('follow-ups.show', $followUp) }}">{{ format_date($followUp->follow_up_date) }}</a></li>
    <li class="breadcrumb-item active">{{ __('Edit') }}</li>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<form method="POST" action="{{ route('follow-ups.update', $followUp) }}" class="card" style="max-width:820px" novalidate data-loading-form>
    @csrf @method('PUT')
    <div class="card-body row g-3">
        <div class="col-md-7"><label class="form-label">{{ __('Patient') }}</label><input class="form-control" disabled value="{{ $followUp->patient->name }} · {{ $followUp->patient->phone }} · {{ $followUp->patient->uhid }}"><div class="form-text">{{ __('The patient cannot be changed. Cancel this and create a new follow-up for someone else.') }}</div></div>
        <div class="col-md-5">
            @if (auth()->user()->hasRole('doctor'))
                <label class="form-label">{{ __('Doctor') }}</label><input class="form-control" disabled value="{{ auth()->user()->doctorProfile?->name ?? 'No doctor profile linked' }}">
            @else
                @include('partials.select', ['name' => 'doctor_id', 'label' => __('Doctor'), 'required' => true, 'options' => $doctors->mapWithKeys(fn ($d) => [$d->id => $d->name.($d->specialization ? ' — '.$d->specialization : '')]), 'value' => $followUp->doctor_id, 'placeholder' => __('Select doctor…')])
            @endif
        </div>
        <div class="col-md-4">@include('partials.field', ['name' => 'follow_up_date', 'label' => __('Date'), 'type' => 'date', 'value' => old('follow_up_date', $followUp->follow_up_date->toDateString()), 'required' => true, 'msg' => 'Choose the date.'])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'follow_up_time', 'label' => __('Time (optional)'), 'type' => 'time', 'value' => old('follow_up_time', $followUp->follow_up_time ? substr($followUp->follow_up_time, 0, 5) : '')])</div>
        <div class="col-md-5">@include('partials.field', ['name' => 'reason', 'label' => __('Reason / purpose'), 'value' => old('reason', $followUp->reason), 'required' => true, 'maxlength' => 200])</div>
        <div class="col-12"><label class="form-label" for="notes">{{ __('Notes') }}</label><textarea name="notes" id="notes" rows="4" maxlength="2000" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $followUp->notes) }}</textarea></div>
    </div>
    <div class="card-footer d-flex justify-content-between"><a href="{{ route('follow-ups.show', $followUp) }}" class="btn btn-light">{{ __('Cancel') }}</a><button class="btn btn-primary px-4">{{ __('Save changes') }}</button></div>
</form>
@endsection
