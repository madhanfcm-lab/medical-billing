@extends('layouts.app')
@section('title', __('Investigations'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('investigations.index') }}">{{ __('Investigations') }}</a></li><li class="breadcrumb-item active">{{ $patient->name }}</li>@endsection
@section('actions')
    @if ($canRequest)<a class="btn btn-primary" href="{{ route('investigations.create', $patient) }}"><i class="bi bi-plus-lg me-1"></i>{{ __('Request tests') }}</a>@endif
@endsection

@section('content')
@include('partials.allergy-banner', ['patient' => $patient])
<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between gap-2">
    <div><strong>{{ $patient->name }}</strong> <span class="text-muted">{{ $patient->uhid }}</span></div>
    @can('records.view')<a href="{{ route('records.index', $patient) }}" class="small">{{ __('Medical records') }}</a>@endcan
</div></div>

@php $anyBillable = $requests->flatMap->items->contains(fn ($i) => $i->isBillable()); @endphp
@if ($canBill && $anyBillable)
<form method="POST" action="{{ route('investigations.bill', $patient) }}" id="bill-form" novalidate data-loading-form>@csrf</form>
@endif

@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach (array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

@forelse ($requests as $r)
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between gap-2">
            <span><strong>{{ format_date($r->requested_on) }}</strong> · {{ $r->doctor->name }}@if ($r->visit) · {{ __('visit of :v1', ['v1' => format_date($r->visit->visit_date)]) }}@endif</span>
            <span class="small text-muted">{{ __(':v1 test(s)', ['v1' => $r->items->count()]) }}</span>
        </div>
        @if ($r->clinical_notes)<div class="card-body border-bottom small">{{ $r->clinical_notes }}</div>@endif
        <ul class="list-group list-group-flush">
        @foreach ($r->items as $i)
            <li class="list-group-item">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        @if ($canBill && $i->isBillable() && $anyBillable)<input class="form-check-input me-2" type="checkbox" form="bill-form" name="items[]" value="{{ $i->id }}" id="bi{{ $i->id }}" aria-label="{{ __('Bill :v1', ['v1' => $i->name]) }}">@endif
                        <strong>{{ $i->name }}</strong>
                        <span class="badge {{ $i->status->badge() }} ms-1">{{ $i->status->label() }}</span>
                        @if ($i->result_flag)<span class="badge {{ $i->result_flag === 'normal' ? 'bg-success' : 'bg-danger' }}">{{ __(\App\Models\InvestigationItem::FLAGS[$i->result_flag] ?? $i->result_flag) }}</span>@endif
                        <div class="small text-muted">{{ $i->category->label() }}@if ($i->instructions) · {{ $i->instructions }}@endif</div>
                        <div class="small">
                            @if ($i->invoiceItem?->invoice)<a href="{{ route('invoices.show', $i->invoiceItem->invoice) }}" class="badge bg-success text-decoration-none">{{ __('Billed') }} {{ $i->invoiceItem->invoice->invoice_number }}</a>
                            @elseif ($i->unit_price !== null && $i->status !== \App\Enums\InvestigationStatus::Cancelled)<span class="badge bg-warning text-dark">{{ __('Not billed') }} · {{ money($i->unit_price) }}</span>
                            @elseif ($i->unit_price === null)<span class="text-muted">{{ __('No charge set') }}</span>@endif
                        </div>
                    </div>
                    <div class="d-flex gap-1 flex-wrap">
                        @if ($canResult && $i->status === \App\Enums\InvestigationStatus::Requested)
                            <form method="POST" action="{{ route('investigations.start', [$patient, $i->id]) }}">@csrf<button class="btn btn-sm btn-outline-info">{{ __('Start') }}</button></form>
                        @endif
                        @if ($canResult && $i->status !== \App\Enums\InvestigationStatus::Cancelled)
                            <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#res{{ $i->id }}">{{ $i->status === \App\Enums\InvestigationStatus::Resulted ? __('Amend result') : __('Enter result') }}</button>
                        @endif
                        @if ($canRequest && $i->status->isOpen() && ! $i->invoiceItem)
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#can{{ $i->id }}">{{ __('Cancel') }}</button>
                        @endif
                    </div>
                </div>

                @if ($i->status === \App\Enums\InvestigationStatus::Resulted || $i->result_summary || $i->documents->isNotEmpty())
                    <div class="mt-2 p-2 bg-body-tertiary rounded small">
                        @if ($i->result_summary)<div style="white-space:pre-line">{{ $i->result_summary }}</div>@endif
                        @foreach ($i->documents as $d)<div><a target="_blank" rel="noopener" href="{{ route('investigations.file', [$patient, $i->id, $d->id]) }}"><i class="bi bi-paperclip"></i> {{ $d->original_name }}</a> <span class="text-muted">({{ $d->size_label }})</span></div>@endforeach
                        @if ($i->resulted_on)<div class="text-muted">{{ __('Resulted :v1', ['v1' => format_date($i->resulted_on)]) }}@if ($i->resultedBy) {{ __('by :v1', ['v1' => $i->resultedBy->name]) }}@endif</div>@endif
                    </div>
                @endif
                @if ($i->status === \App\Enums\InvestigationStatus::Cancelled)<div class="mt-1 small text-muted">{{ __('Cancelled') }}: {{ $i->cancel_reason }}</div>@endif

                @if ($canResult && $i->status !== \App\Enums\InvestigationStatus::Cancelled)
                <form method="POST" action="{{ route('investigations.result', [$patient, $i->id]) }}" enctype="multipart/form-data" class="collapse mt-2" id="res{{ $i->id }}" novalidate data-loading-form>@csrf
                    <div class="row g-2">
                        <div class="col-12"><label class="form-label small mb-0" for="rs{{ $i->id }}">{{ __('Result') }}</label><textarea id="rs{{ $i->id }}" name="result_summary" rows="3" maxlength="5000" class="form-control">{{ $i->result_summary }}</textarea></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-0" for="rf{{ $i->id }}">{{ __('Finding') }}</label><select id="rf{{ $i->id }}" name="result_flag" class="form-select form-select-sm"><option value="">—</option>@foreach ($flags as $k => $l)<option value="{{ $k }}" @selected($i->result_flag === $k)>{{ __($l) }}</option>@endforeach</select></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-0" for="rd{{ $i->id }}">{{ __('Date') }}</label><input id="rd{{ $i->id }}" type="date" name="resulted_on" class="form-control form-control-sm" max="{{ today()->toDateString() }}" value="{{ $i->resulted_on?->toDateString() ?? today()->toDateString() }}"></div>
                        <div class="col-12 col-md-6"><label class="form-label small mb-0" for="rx{{ $i->id }}">{{ __('Report file (PDF, JPG, PNG, WebP)') }}</label><input id="rx{{ $i->id }}" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="form-control form-control-sm"></div>
                        <div class="col-12 text-end"><button class="btn btn-sm btn-primary">{{ __('Save result') }}</button></div>
                    </div></form>
                @endif
                @if ($canRequest && $i->status->isOpen() && ! $i->invoiceItem)
                <form method="POST" action="{{ route('investigations.cancel', [$patient, $i->id]) }}" class="collapse mt-2" id="can{{ $i->id }}" novalidate>@csrf
                    <div class="input-group input-group-sm"><input name="reason" class="form-control" maxlength="255" minlength="3" required placeholder="{{ __('Why is this test being cancelled?') }}" aria-label="{{ __('Reason for cancelling') }}"><button class="btn btn-danger">{{ __('Cancel test') }}</button></div></form>
                @endif
            </li>
        @endforeach
        </ul>
    </div>
@empty
    <div class="card"><div class="card-body">@include('partials.empty', ['icon' => 'bi-clipboard2-pulse', 'text' => __('No investigations have been requested for this patient.')])</div></div>
@endforelse

@if ($canBill && $anyBillable)
<div class="card"><div class="card-body">
    <h2 class="h6">{{ __('Bill the ticked tests') }}</h2>
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3"><label class="form-label small mb-0" for="pa">{{ __('Payment now (optional)') }}</label><input id="pa" form="bill-form" type="number" min="0" step="0.01" name="pay_amount" class="form-control form-control-sm" value="{{ old('pay_amount') }}"></div>
        <div class="col-6 col-md-3"><label class="form-label small mb-0" for="pm">{{ __('Mode') }}</label><select id="pm" form="bill-form" name="pay_mode" class="form-select form-select-sm"><option value="">—</option>@foreach ($modes as $k => $label)<option value="{{ $k }}" @selected(old('pay_mode') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-6 col-md-3"><label class="form-label small mb-0" for="pr">{{ __('Reference') }}</label><input id="pr" form="bill-form" name="pay_reference" class="form-control form-control-sm" value="{{ old('pay_reference') }}"></div>
        <div class="col-12 col-md-3"><button form="bill-form" class="btn btn-success btn-sm w-100"><i class="bi bi-receipt me-1"></i>{{ __('Bill selected tests') }}</button></div>
    </div>
    <div class="form-text">{{ __('One invoice for the ticked tests, separate from the consultation bill. Each test can be billed once.') }}</div>
</div></div>
@endif
@endsection
