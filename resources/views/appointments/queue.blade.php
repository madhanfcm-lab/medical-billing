@extends('layouts.app')
@section('title', __('Waiting queue'))
@section('subtitle', __('Today, :v1. Patients who have arrived, who is with the doctor, and who has been seen.', ['v1' => format_date(today())]))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('appointments.index') }}">{{ __('Appointments') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Queue') }}</li>
@endsection
@section('actions')
    @can('appointments.manage')
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#walkInModal"><i class="bi bi-person-plus me-1"></i>{{ __('Walk-in patient') }}</button>
    @endcan
@endsection

@section('content')
@php
    $canBill = auth()->user()->can('invoices.create');
    $row = function ($a, $mode) use ($canBill) { return compact('a', 'mode', 'canBill'); };
@endphp
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="row g-3 mb-3">
    @foreach ([[__('Waiting'), $waiting->count(), 'text-primary'], [__('With the doctor'), $inConsultation->count(), 'text-warning'], [__('Seen today'), $seen->count(), 'text-success'], [__('Still expected'), $expected->count(), '']] as [$label, $n, $cls])
        <div class="col-6 col-md-3"><div class="card mini-stat h-100"><div class="stat-label">{{ $label }}</div><div class="v {{ $cls }}">{{ $n }}</div></div></div>
    @endforeach
</div>

<div class="card mb-3"><div class="card-header d-flex justify-content-between"><span><i class="bi bi-hourglass-split me-1"></i>{{ __('Waiting') }}</span><span class="small text-muted">{{ __('In arrival order') }}</span></div>
    <div class="card-body p-0">
        @forelse ($waiting as $a)
            @include('appointments._queue-row', $row($a, 'waiting'))
        @empty
            <div class="p-4 text-center text-muted">{{ __('Nobody is waiting.') }}</div>
        @endforelse
    </div>
</div>

<div class="card mb-3"><div class="card-header"><i class="bi bi-person-workspace me-1"></i>{{ __('With the doctor') }}</div>
    <div class="card-body p-0">
        @forelse ($inConsultation as $a)
            @include('appointments._queue-row', $row($a, 'with'))
        @empty
            <div class="p-4 text-center text-muted">{{ __('No consultation in progress.') }}</div>
        @endforelse
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-calendar-check me-1"></i>{{ __('Still expected today') }}</div>
        <div class="card-body p-0">
            @forelse ($expected as $a)
                <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                    <div><a href="{{ route('appointments.show', $a) }}" class="fw-semibold">{{ $a->patient->name }}</a><div class="small text-muted">{{ $a->time_label }} · {{ $a->doctor->name }}</div></div>
                    @can('manage', $a)
                        <button type="button" class="btn btn-sm btn-primary js-action" data-url="{{ route('appointments.check-in', $a) }}" data-method="POST"
                                data-title="Check in {{ e($a->patient->name) }}?" data-text="This adds them to the waiting queue for {{ e($a->doctor->name) }}." data-confirm="Yes, check in"><i class="bi bi-box-arrow-in-right me-1"></i>{{ __('Arrived') }}</button>
                    @endcan
                </div>
            @empty
                <div class="p-4 text-center text-muted">{{ __('No more booked patients today.') }}</div>
            @endforelse
        </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-check2-circle me-1"></i>{{ __('Seen today') }}</div>
        <div class="card-body p-0">
            @forelse ($seen as $a)
                <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                    <div><a href="{{ route('appointments.show', $a) }}" class="fw-semibold">{{ $a->patient->name }}</a><div class="small text-muted">{{ $a->doctor->name }} · {{ format_datetime($a->updated_at) }}</div></div>
                    @if ($canBill && $a->visit)<a class="btn btn-sm btn-outline-primary" href="{{ route('invoices.create', ['visit' => $a->visit_id]) }}"><i class="bi bi-receipt me-1"></i>{{ __('Bill') }}</a>@endif
                </div>
            @empty
                <div class="p-4 text-center text-muted">{{ __('Nobody has been seen yet.') }}</div>
            @endforelse
        </div></div></div>
</div>

@include('appointments._complete-modal')

@can('appointments.manage')
<div class="modal fade" id="walkInModal" tabindex="-1" aria-labelledby="walkInTitle" aria-hidden="true"><div class="modal-dialog modal-lg"><form method="POST" action="{{ route('appointments.walk-in') }}" class="modal-content" data-loading-form novalidate>
    @csrf
    <div class="modal-header"><h2 class="modal-title h5" id="walkInTitle">{{ __('Walk-in patient') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body row g-3">
        <p class="text-muted small mb-0">{{ __('The patient joins the waiting queue straight away. No time slot is needed.') }}</p>
        <div class="col-12">
            <label for="wi_patient" class="form-label">{{ __('Existing patient') }}</label>
            <select name="patient_id" id="wi_patient" class="form-select js-patient-select" data-url="{{ route('patients.search') }}" data-dropdown-parent="#walkInModal"></select>
        </div>
        @can('patients.manage')
        <div class="col-12"><div class="small text-muted mb-1">{{ __('Or register a new patient (leave the search above empty):') }}</div>
            <div class="row g-2">
                <div class="col-md-5"><input class="form-control" name="new_patient[name]" placeholder="{{ __('Name') }}" value="{{ old('new_patient.name') }}" maxlength="150" aria-label="{{ __('New patient name') }}"></div>
                <div class="col-md-3"><select class="form-select" name="new_patient[gender]" aria-label="{{ __('Gender') }}"><option value="">{{ __('Gender') }}</option>@foreach (\App\Enums\Gender::cases() as $g)<option value="{{ $g->value }}" @selected(old('new_patient.gender') === $g->value)>{{ $g->label() }}</option>@endforeach</select></div>
                <div class="col-md-4"><input class="form-control" name="new_patient[phone]" placeholder="{{ __('Mobile number') }}" value="{{ old('new_patient.phone') }}" inputmode="tel" aria-label="{{ __('New patient mobile number') }}"></div>
            </div>
        </div>
        @endcan
        <div class="col-md-6">
            <label for="wi_doctor" class="form-label">{{ __('Doctor') }} <span class="text-danger">*</span></label>
            <select name="doctor_id" id="wi_doctor" class="form-select" required><option value="">{{ __('Select doctor…') }}</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((int) old('doctor_id') === $d->id)>{{ $d->name }}@if ($d->specialization) — {{ $d->specialization }}@endif</option>@endforeach</select>
        </div>
        <div class="col-md-6">
            <label for="wi_type" class="form-label">{{ __('Type') }}</label>
            <select name="appointment_type" id="wi_type" class="form-select"><option value="">{{ __('Not specified') }}</option>@foreach ($types as $t)<option value="{{ $t->value }}" @selected(old('appointment_type') === $t->value)>{{ $t->label() }}</option>@endforeach</select>
        </div>
        <div class="col-12"><label for="wi_reason" class="form-label">{{ __('Reason (optional)') }}</label><input class="form-control" name="reason" id="wi_reason" maxlength="255" value="{{ old('reason') }}" placeholder="{{ __('e.g. Fever since two days') }}"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>{{ __('Add to queue') }}</button></div>
</form></div></div>
@endcan
@endsection

@push('scripts')
<script>
// The queue is a live list: it refreshes by itself unless someone is typing in the walk-in form.
setTimeout(function refresh() {
    var open = document.querySelector('#walkInModal.show');
    if (!open && !document.hidden) { location.reload(); } else { setTimeout(refresh, 30000); }
}, 60000);
@if ($errors->any() && old('doctor_id') !== null)
document.addEventListener('DOMContentLoaded', function () { var m = document.getElementById('walkInModal'); if (m && window.bootstrap) { new bootstrap.Modal(m).show(); } });
@endif
</script>
@endpush
