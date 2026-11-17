@extends('layouts.app')
@section('title', 'Enquiry · '.$enquiry->name)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('enquiries.index') }}">{{ __('Enquiries') }}</a></li>
    <li class="breadcrumb-item active">{{ $enquiry->name }}</li>
@endsection
@section('actions')
    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-success"><i class="bi bi-whatsapp me-1"></i>{{ __('WhatsApp') }}</a>
    <a href="tel:+91{{ $enquiry->phone }}" class="btn btn-outline-secondary"><i class="bi bi-telephone me-1"></i>{{ __('Call') }}</a>
    @can('enquiries.manage')
        @if ($enquiry->status->isOpen())
            <form method="POST" action="{{ route('enquiries.book', $enquiry) }}" class="d-inline" data-book-enquiry>@csrf<button class="btn btn-primary"><i class="bi bi-calendar-plus me-1"></i>{{ __('Book appointment') }}</button></form>
        @endif
    @endcan
@endsection

@section('content')
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Details') }}</span><span class="badge {{ $enquiry->status->badge() }}">{{ $enquiry->status->label() }}</span></div><div class="card-body">
            <dl class="row mb-0 detail-list">
                <dt class="col-sm-4">{{ __('Name') }}</dt><dd class="col-sm-8">{{ $enquiry->name }}</dd>
                <dt class="col-sm-4">{{ __('Mobile') }}</dt><dd class="col-sm-8"><a href="tel:+91{{ $enquiry->phone }}">{{ $enquiry->phone }}</a>@if ($enquiry->email) · {{ $enquiry->email }}@endif</dd>
                <dt class="col-sm-4">{{ __('Interested in') }}</dt><dd class="col-sm-8">{{ $enquiry->treatment ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Would like to come') }}</dt><dd class="col-sm-8">{{ $enquiry->preferred_date ? format_date($enquiry->preferred_date) : '—' }}{{ $enquiry->time_slot ? ' · '.$enquiry->time_slot : '' }}</dd>
                <dt class="col-sm-4">{{ __('Message') }}</dt><dd class="col-sm-8">{!! $enquiry->message ? nl2br(e($enquiry->message)) : '—' !!}</dd>
                <dt class="col-sm-4">{{ __('Branch') }}</dt><dd class="col-sm-8">{{ $enquiry->branch?->name ?? '—' }}</dd>
                <dt class="col-sm-4">{{ __('Came in by') }}</dt><dd class="col-sm-8">{{ $enquiry->source_label }} · {{ format_datetime($enquiry->created_at) }}</dd>
                @if ($enquiry->contacted_at)<dt class="col-sm-4">{{ __('First contacted') }}</dt><dd class="col-sm-8">{{ format_datetime($enquiry->contacted_at) }}{{ $enquiry->contactedBy ? ' by '.$enquiry->contactedBy->name : '' }}</dd>@endif
                @if ($enquiry->patient)<dt class="col-sm-4">{{ __('Patient') }}</dt><dd class="col-sm-8"><a href="{{ route('patients.show', $enquiry->patient) }}">{{ $enquiry->patient->name }} ({{ $enquiry->patient->uhid }})</a></dd>@endif
                @if ($enquiry->appointment)<dt class="col-sm-4">{{ __('Appointment') }}</dt><dd class="col-sm-8"><a href="{{ route('appointments.show', $enquiry->appointment) }}">{{ $enquiry->appointment->booking_number }} · {{ format_date($enquiry->appointment->appointment_date) }}</a></dd>@endif
                @if ($enquiry->closed_reason)<dt class="col-sm-4">{{ __('Closed because') }}</dt><dd class="col-sm-8">{{ $enquiry->closed_reason }}</dd>@endif
            </dl>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="card mb-3"><div class="card-header">{{ __('Notes') }}</div><div class="card-body">
            <div class="small mb-3" style="white-space:pre-line">{{ $enquiry->notes ?: 'No notes yet.' }}</div>
            @can('enquiries.manage')
                <form method="POST" action="{{ route('enquiries.note', $enquiry) }}" class="d-flex gap-2">@csrf
                    <input name="note" class="form-control form-control-sm" maxlength="500" placeholder="{{ __('e.g. Rang, will come Saturday') }}" required>
                    <button class="btn btn-sm btn-outline-primary">{{ __('Add') }}</button></form>
            @endcan
        </div></div>
        @can('enquiries.manage')
            @if ($enquiry->status->isOpen())
                <div class="card"><div class="card-header">{{ __('What happened?') }}</div><div class="card-body d-grid gap-2">
                    @if ($enquiry->status === \App\Enums\EnquiryStatus::New)
                        <form method="POST" action="{{ route('enquiries.contacted', $enquiry) }}" class="d-flex gap-2">@csrf
                            <input name="note" class="form-control form-control-sm" maxlength="500" placeholder="{{ __('What did they say? (optional)') }}">
                            <button class="btn btn-sm btn-info text-nowrap"><i class="bi bi-telephone-outbound me-1"></i>{{ __('We contacted them') }}</button></form>
                    @endif
                    <form method="POST" action="{{ route('enquiries.close', $enquiry) }}" class="d-flex gap-2">@csrf
                        <input name="reason" class="form-control form-control-sm" maxlength="200" placeholder="{{ __('Why close it? e.g. Not interested') }}" required>
                        <button class="btn btn-sm btn-outline-danger text-nowrap">{{ __('Close') }}</button></form>
                </div></div>
            @elseif ($enquiry->status === \App\Enums\EnquiryStatus::Closed)
                <form method="POST" action="{{ route('enquiries.reopen', $enquiry) }}">@csrf<button class="btn btn-outline-secondary w-100">{{ __('Re-open this enquiry') }}</button></form>
            @endif
        @endcan
    </div>
</div>
@endsection
