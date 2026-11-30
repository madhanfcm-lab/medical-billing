@extends('layouts.app')
@section('title', $enquiry->typeLabel().' · '.$enquiry->name)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.site-enquiries.index') }}">{{ __('Website enquiries') }}</a></li>
    <li class="breadcrumb-item active">#{{ $enquiry->id }}</li>
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3"><div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div><span class="badge text-bg-light border">{{ $enquiry->typeLabel() }}</span> <span class="text-muted small ms-1">{{ format_datetime($enquiry->created_at) }}</span></div>
                <span class="badge bg-primary fs-6">{{ $enquiry->statusLabel() }}</span>
            </div>
            <dl class="row mb-0">
                <dt class="col-sm-4">{{ __('Name') }}</dt><dd class="col-sm-8">{{ $enquiry->name }}</dd>
                <dt class="col-sm-4">{{ __('Email') }}</dt><dd class="col-sm-8"><a href="mailto:{{ $enquiry->email }}">{{ $enquiry->email }}</a></dd>
                <dt class="col-sm-4">{{ __('Phone') }}</dt><dd class="col-sm-8">{{ $enquiry->phone ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Organisation') }}</dt><dd class="col-sm-8">{{ $enquiry->organization ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Subject') }}</dt><dd class="col-sm-8">{{ $enquiry->subject ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Product') }}</dt><dd class="col-sm-8">{{ $enquiry->product ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Plan') }}</dt><dd class="col-sm-8">{{ $enquiry->plan ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Clinic type') }}</dt><dd class="col-sm-8">{{ $enquiry->clinic_type ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Doctors') }}</dt><dd class="col-sm-8">{{ $enquiry->doctors ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Branches') }}</dt><dd class="col-sm-8">{{ $enquiry->branches ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Source') }}</dt><dd class="col-sm-8">{{ $enquiry->source ?: '—' }}</dd>
                <dt class="col-sm-4">{{ __('Notified') }}</dt><dd class="col-sm-8">{{ $enquiry->notified_at ? __('E-mailed').' '.format_datetime($enquiry->notified_at) : __('Saved only') }}</dd>
            </dl>
            <hr>
            <h2 class="h6">{{ __('Message') }}</h2>
            <p class="mb-0" style="white-space:pre-line">{{ $enquiry->message ?: '—' }}</p>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="card mb-3"><div class="card-body">
            <form method="post" action="{{ route('platform.site-enquiries.status', $enquiry) }}" class="d-flex gap-2 align-items-end">
                @csrf @method('PUT')
                <div class="flex-grow-1"><label class="form-label" for="status">{{ __('Status') }}</label>
                    <select id="status" name="status" class="form-select">@foreach (\App\Models\SiteEnquiry::STATUSES as $k => $l)<option value="{{ $k }}" @selected($enquiry->status === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <button class="btn btn-primary">{{ __('Update') }}</button>
            </form>
            <hr>
            <form method="post" action="{{ route('platform.site-enquiries.follow-up', $enquiry) }}" class="d-flex gap-2 align-items-end">
                @csrf @method('PUT')
                <div class="flex-grow-1"><label class="form-label" for="fu">{{ __('Follow-up date') }}</label><input id="fu" type="date" name="follow_up_on" class="form-control" value="{{ $enquiry->follow_up_on?->format('Y-m-d') }}"></div>
                <button class="btn btn-outline-primary">{{ __('Save') }}</button>
            </form>
        </div></div>
        <div class="card mb-3"><div class="card-body">
            <form method="post" action="{{ route('platform.site-enquiries.note', $enquiry) }}">
                @csrf
                <label class="form-label" for="note">{{ __('Internal note') }}</label>
                <textarea id="note" name="note" rows="3" class="form-control @error('note') is-invalid @enderror" required maxlength="2000"></textarea>
                @error('note')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <button class="btn btn-primary mt-2">{{ __('Add note') }}</button>
            </form>
        </div></div>
        <div class="card"><div class="card-body">
            <h2 class="h6">{{ __('History') }}</h2>
            <ul class="list-unstyled mb-0">
                @foreach ($enquiry->events as $ev)
                    <li class="mb-2 pb-2 border-bottom small">
                        <div class="text-muted">{{ format_datetime($ev->created_at) }} · {{ $ev->user?->name ?? __('Website') }}</div>
                        @if ($ev->kind === 'status')<div>{{ __('Status changed') }}: <strong>{{ \App\Models\SiteEnquiry::STATUSES[$ev->from_status] ?? $ev->from_status }}</strong> → <strong>{{ \App\Models\SiteEnquiry::STATUSES[$ev->to_status] ?? $ev->to_status }}</strong></div>
                        @elseif ($ev->kind === 'note')<div class="fw-semibold">{{ __('Note') }}</div>@endif
                        @if ($ev->note)<div style="white-space:pre-line">{{ $ev->note }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </div></div>
    </div>
</div>
@endsection
