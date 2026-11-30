@extends('layouts.app')
@section('title', $plan->title)
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('care-plans.index', $patient) }}">{{ __('Care plans') }}</a></li><li class="breadcrumb-item active">{{ $plan->title }}</li>@endsection
@section('actions')
    <a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="{{ route('care-plans.print', [$patient, $plan]) }}"><i class="bi bi-printer me-1"></i>{{ __('Print estimate') }}</a>
    @if ($canManage && $plan->status->isOpen())<a class="btn btn-outline-primary" href="{{ route('care-plans.edit', [$patient, $plan]) }}"><i class="bi bi-pencil me-1"></i>{{ __('Change') }}</a>@endif
@endsection

@section('content')
@php $billable = $plan->items->filter(fn ($i) => $i->status !== \App\Enums\CarePlanItemStatus::Cancelled && ! $i->invoiceItem); @endphp
@include('partials.allergy-banner', ['patient' => $patient])
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach (array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between gap-3">
    <div>
        <div><strong>{{ $patient->name }}</strong> <span class="text-muted">{{ $patient->uhid }}</span></div>
        <div class="mt-1"><span class="badge {{ $plan->status->badge() }}">{{ $plan->status->label() }}</span>
            <span class="small text-muted ms-1">{{ $plan->doctor->name }} · {{ format_date($plan->created_at) }}@if ($plan->accepted_on) · {{ __('accepted :v1', ['v1' => format_date($plan->accepted_on)]) }}@endif</span></div>
        @if ($plan->notes)<div class="small mt-2" style="white-space:pre-line">{{ $plan->notes }}</div>@endif
        @if ($plan->cancel_reason)<div class="small text-muted mt-1">{{ __('Cancelled') }}: {{ $plan->cancel_reason }}</div>@endif
    </div>
    <div class="text-end">
        <div class="h5 mb-0">{{ money($totals['estimate']) }}</div><div class="small text-muted">{{ __('Estimate (including GST)') }}</div>
        <div class="small mt-1">{{ __('Billed') }} {{ money($totals['billed']) }} · {{ __('Not yet billed') }} {{ money($totals['remaining']) }}</div>
    </div>
</div>
@if ($canManage && $plan->status === \App\Enums\CarePlanStatus::Proposed)
    <div class="card-footer"><form method="POST" action="{{ route('care-plans.accept', [$patient, $plan]) }}" class="d-inline">@csrf<button class="btn btn-sm btn-info"><i class="bi bi-hand-thumbs-up me-1"></i>{{ __('Patient accepted this plan') }}</button></form></div>
@endif
</div>

<div class="card mb-3"><div class="table-responsive ph-stack"><table class="table align-middle mb-0">
    <thead class="table-light"><tr>@if ($canBill && $billable->isNotEmpty())<th style="width:36px"></th>@endif<th>{{ __('Procedure') }}</th><th class="text-end">{{ __('Qty') }}</th><th class="text-end">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($plan->items as $i)
        <tr>
            @if ($canBill && $billable->isNotEmpty())<td>@if ($billable->contains('id', $i->id))<input type="checkbox" class="form-check-input" form="bill-form" name="items[]" value="{{ $i->id }}" aria-label="{{ __('Bill :v1', ['v1' => $i->description]) }}">@endif</td>@endif
            <td class="ph-name"><strong>{{ $i->description }}</strong>@if ($i->notes)<div class="small text-muted">{{ $i->notes }}</div>@endif</td>
            <td class="text-end" data-label="{{ __('Qty') }}">{{ $i->quantity }}</td>
            <td class="text-end" data-label="{{ __('Amount') }}">{{ money($i->total()) }}@if ((float) $i->gst_percent > 0)<div class="small text-muted">{{ __('incl. :v1% GST', ['v1' => (float) $i->gst_percent]) }}</div>@endif</td>
            <td data-label="{{ __('Status') }}"><span class="badge {{ $i->status->badge() }}">{{ $i->status->label() }}</span>@if ($i->done_on) <span class="small text-muted">{{ format_date($i->done_on) }}</span>@endif
                @if ($i->invoiceItem?->invoice)<a href="{{ route('invoices.show', $i->invoiceItem->invoice) }}" class="badge bg-success text-decoration-none">{{ __('Billed') }} {{ $i->invoiceItem->invoice->invoice_number }}</a>@elseif ($i->status !== \App\Enums\CarePlanItemStatus::Cancelled)<span class="badge bg-warning text-dark">{{ __('Not billed') }}</span>@endif</td>
            <td class="text-end text-nowrap">
                @if ($canManage && $plan->status->isOpen() && $i->status === \App\Enums\CarePlanItemStatus::Planned)
                    <form method="POST" action="{{ route('care-plans.done', [$patient, $plan, $i->id]) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-success">{{ __('Mark done') }}</button></form>
                    @unless ($i->invoiceItem)<form method="POST" action="{{ route('care-plans.items.cancel', [$patient, $plan, $i->id]) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">{{ __('Cancel') }}</button></form>@endunless
                @endif
            </td>
        </tr>
    @endforeach
    </tbody></table></div></div>

@if ($canBill && $billable->isNotEmpty() && $plan->status !== \App\Enums\CarePlanStatus::Cancelled)
<form method="POST" action="{{ route('care-plans.bill', [$patient, $plan]) }}" id="bill-form" class="card mb-3" novalidate data-loading-form>@csrf
    <div class="card-body">
        <h2 class="h6">{{ __('Bill the ticked procedures') }}</h2>
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3"><label class="form-label small mb-0" for="pa">{{ __('Payment now (optional)') }}</label><input id="pa" type="number" min="0" step="0.01" name="pay_amount" class="form-control form-control-sm" value="{{ old('pay_amount') }}"></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-0" for="pm">{{ __('Mode') }}</label><select id="pm" name="pay_mode" class="form-select form-select-sm"><option value="">—</option>@foreach ($modes as $k => $label)<option value="{{ $k }}" @selected(old('pay_mode') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-0" for="pr">{{ __('Reference') }}</label><input id="pr" name="pay_reference" class="form-control form-control-sm" value="{{ old('pay_reference') }}"></div>
            <div class="col-12 col-md-3"><button class="btn btn-success btn-sm w-100"><i class="bi bi-receipt me-1"></i>{{ __('Bill selected') }}</button></div>
        </div>
        <div class="form-text">{{ __('One invoice for the ticked procedures, separate from the consultation bill. Each procedure can be billed once.') }}</div>
    </div>
</form>
@endif

@if ($canManage && $plan->status->isOpen() && ! $plan->items->contains(fn ($i) => $i->invoiceItem))
<form method="POST" action="{{ route('care-plans.cancel', [$patient, $plan]) }}" class="mb-4" novalidate>@csrf
    <div class="input-group input-group-sm" style="max-width:520px"><input name="reason" class="form-control" maxlength="255" minlength="3" required placeholder="{{ __('Why is the whole plan being cancelled?') }}" aria-label="{{ __('Reason for cancelling the plan') }}"><button class="btn btn-outline-danger">{{ __('Cancel the plan') }}</button></div></form>
@endif
@endsection
