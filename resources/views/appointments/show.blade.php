@extends('layouts.app')
@section('title', 'Appointment '.$appointment->booking_number)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('appointments.index') }}">{{ __('Appointments') }}</a></li>
    <li class="breadcrumb-item active">{{ $appointment->booking_number }}</li>
@endsection
@section('actions')
    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-success"><i class="bi bi-whatsapp me-1"></i>{{ __('WhatsApp') }}</a>
    <a href="{{ route('appointments.slip', $appointment) }}" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>{{ __('Print slip') }}</a>
    @can('complete', $appointment)
        <button class="btn btn-info text-white js-action" data-url="{{ route('appointments.complete', $appointment) }}" data-method="POST" data-title="{{ __('Mark as completed?') }}" data-text="{{ $appointment->patient->name }} has been seen by {{ $appointment->doctor->name }}." data-confirm="Yes, completed"><i class="bi bi-check-all me-1"></i>{{ __('Completed') }}</button>
    @endcan
    @can('manage', $appointment)
        @if ($appointment->appointment_date->isToday())
            <button class="btn btn-primary js-action" data-url="{{ route('appointments.check-in', $appointment) }}" data-method="POST" data-title="Check in {{ $appointment->patient->name }}?" data-text="This opens today's visit with {{ $appointment->doctor->name }}." data-confirm="Yes, check in"><i class="bi bi-box-arrow-in-right me-1"></i>{{ __('Patient arrived') }}</button>
        @endif
        <a href="{{ route('appointments.edit', $appointment) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i>{{ __('Change') }}</a>
        <button class="btn btn-outline-danger js-cancel-appt" data-url="{{ route('appointments.cancel', $appointment) }}" data-name="{{ $appointment->patient->name }}"><i class="bi bi-x-circle me-1"></i>{{ __('Cancel') }}</button>
    @endcan
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
@if ($appointment->isOverdue())
    <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2"><span><i class="bi bi-exclamation-triangle me-1"></i>{{ __('This appointment was on :v1 and the patient did not arrive.', ['v1' => format_date($appointment->appointment_date)]) }}</span>
        @can('manage', $appointment)<button class="btn btn-sm btn-outline-dark js-action" data-url="{{ route('appointments.no-show', $appointment) }}" data-method="POST" data-title="{{ __('Mark as no-show?') }}" data-text="{{ $appointment->patient->name }} did not come." data-confirm="Yes, no-show">{{ __('Mark as no-show') }}</button>@endcan</div>
@endif
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Details') }}</span> @include('appointments._status', ['appointment' => $appointment])</div><div class="card-body">
            <dl class="row mb-0 detail-list">
                <dt class="col-sm-4">{{ __('Patient') }}</dt><dd class="col-sm-8"><a href="{{ route('patients.show', $appointment->patient_id) }}">{{ $appointment->patient->name }}</a> · {{ $appointment->patient->phone }}</dd>
                <dt class="col-sm-4">{{ __('When') }}</dt><dd class="col-sm-8">{{ $appointment->appointment_date->translatedFormat('l, d-m-Y') }} · {{ $appointment->time_label }} <span class="text-muted">{{ __('(:v1 min)', ['v1' => $appointment->duration_minutes]) }}</span></dd>
                <dt class="col-sm-4">{{ __('Doctor') }}</dt><dd class="col-sm-8">{{ $appointment->doctor->name }}</dd>
                <dt class="col-sm-4">{{ __('Branch') }}</dt><dd class="col-sm-8">{{ $appointment->branch->name }}</dd>
                @if ($appointment->appointment_type)<dt class="col-sm-4">{{ __('Type') }}</dt><dd class="col-sm-8">{{ $appointment->appointment_type->label() }}</dd>@endif
                <dt class="col-sm-4">{{ __('Reason') }}</dt><dd class="col-sm-8">{{ $appointment->reason ?: '—' }}</dd>
                @if ($appointment->visit)<dt class="col-sm-4">{{ __('Visit') }}</dt><dd class="col-sm-8"><a href="{{ route('visits.show', $appointment->visit) }}">{{ __('Opened on :v1', ['v1' => format_date($appointment->visit->visit_date)]) }}</a></dd>@endif
                @if ($appointment->cancel_reason)<dt class="col-sm-4">{{ __('Cancel reason') }}</dt><dd class="col-sm-8">{{ $appointment->cancel_reason }}</dd>@endif
                <dt class="col-sm-4">{{ __('Booked') }}</dt><dd class="col-sm-8">{{ format_datetime($appointment->created_at) }} by {{ $appointment->creator?->name ?? '—' }}</dd>
            </dl>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="card"><div class="card-header">{{ __('Confirmation') }}</div><div class="card-body">
            @if ($appointment->status === \App\Enums\AppointmentStatus::Confirmed)
                <div class="d-flex gap-2 align-items-start"><i class="bi bi-patch-check-fill text-success fs-4"></i><div>
                    <div class="fw-semibold">{{ __('Confirmed by the patient') }}</div>
                    <div class="small text-muted">{{ __(':v1 · :v2 · recorded by :v3', ['v1' => $appointment->confirmed_via?->label(), 'v2' => format_datetime($appointment->confirmed_at), 'v3' => $appointment->confirmer?->name ?? '—']) }}</div>
                    @if ($appointment->confirmation_note)<div class="small mt-1">“{{ $appointment->confirmation_note }}”</div>@endif
                </div></div>
            @elseif ($appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                <p class="text-muted small">{{ __('Ring or message the patient and ask them to confirm. The WhatsApp button has the message ready.') }}</p>
                @can('manage', $appointment)
                    <button class="btn btn-success js-confirm-appt" data-url="{{ route('appointments.confirm', $appointment) }}" data-name="{{ $appointment->patient->name }}"><i class="bi bi-check2-circle me-1"></i>{{ __('Patient confirmed') }}</button>
                @endcan
            @else
                <p class="text-muted mb-0">{{ $appointment->status->label() }}.</p>
            @endif
        </div></div>
    </div>
</div>
@include('appointments._modals')
@endsection
