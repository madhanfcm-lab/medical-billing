@extends('layouts.app')
@section('title', __('Dispense medicines'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('pharmacy.index') }}">{{ __('Pharmacy') }}</a></li><li class="breadcrumb-item active">{{ $rx->patient?->name }}</li>@endsection

@section('content')
@php $canDispense = auth()->user()->can('pharmacy.dispense'); $canBill = auth()->user()->can('pharmacy.bill'); $anyOpen = $states->contains(fn ($s) => $s['blocked'] === null); @endphp
@include('partials.allergy-banner', ['patient' => $rx->patient])
<div class="card mb-4">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div><strong>{{ $rx->patient?->name }}</strong> <span class="text-muted">{{ $rx->patient?->uhid }}</span>
            <div class="small text-muted">{{ __('Prescribed :v1 by :v2', ['v1' => format_date($rx->prescribed_on), 'v2' => $rx->doctor?->name ?? '—']) }} · {{ __('version :v1', ['v1' => $rx->version]) }}</div></div>
        <div>@if ($rx->isFinal())<span class="badge bg-success">{{ __('Final') }}</span>@else<span class="badge bg-secondary">{{ $rx->statusLabel() }}</span>@endif</div>
    </div>
</div>

@if (! $rx->isFinal())
    <div class="alert alert-warning">{{ $rx->isSuperseded() ? __('This prescription was replaced by a corrected version. Dispense the newest one.') : __('Only a finalized prescription can be dispensed.') }}</div>
@endif

<form method="POST" action="{{ route('pharmacy.dispense', $rx) }}" class="card mb-4" novalidate data-loading-form id="dispense-form">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ $key }}">
    <div class="card-header">{{ __('Prescribed medicines') }}</div>
    <div class="table-responsive ph-stack"><table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>{{ __('Medicine') }}</th><th class="text-end">{{ __('Prescribed') }}</th><th class="text-end">{{ __('Dispensed') }}</th><th class="text-end">{{ __('Left') }}</th><th class="text-end">{{ __('In stock') }}</th><th class="text-end">{{ __('Price') }}</th><th style="width:140px">{{ __('Dispense now') }}</th></tr></thead>
        <tbody>@foreach ($states as $s)
            @php $i = $s['item']; $max = min($s['remaining'], $s['available']); @endphp
            <tr>
                <td class="ph-name"><strong>{{ $i->drug }}</strong>@if ($i->dose || $i->frequency)<div class="small text-muted">{{ trim($i->dose.' '.$i->frequency) }}</div>@endif
                    @if ($s['blocked'])<div class="small text-danger">{{ $s['blocked'] }}</div>@endif</td>
                <td class="text-end" data-label="{{ __('Prescribed') }}">{{ $s['prescribed'] ?? '—' }}</td>
                <td class="text-end" data-label="{{ __('Dispensed') }}">{{ $s['dispensed'] }}</td>
                <td class="text-end fw-semibold" data-label="{{ __('Left') }}">{{ $s['remaining'] }}</td>
                <td class="text-end @if ($s['stockItem'] && $s['available'] < $s['remaining']) text-danger @endif" data-label="{{ __('In stock') }}">{{ $s['stockItem'] ? $s['available'] : '—' }}</td>
                <td class="text-end" data-label="{{ __('Price') }}">{{ $s['price'] !== null ? money($s['price']) : '—' }}</td>
                <td class="ph-qty" data-label="{{ __('Dispense now') }}">@if ($canDispense && $rx->isFinal() && $s['blocked'] === null)
                        <input type="number" inputmode="numeric" min="0" max="{{ $s['remaining'] }}" step="1" name="lines[{{ $i->id }}][quantity]" value="{{ old('lines.'.$i->id.'.quantity', 0) }}" class="form-control form-control-sm text-end @error('lines.'.$i->id) is-invalid @enderror" aria-label="{{ __('Quantity to dispense for :v1', ['v1' => $i->drug]) }}" data-max="{{ $s['remaining'] }}" data-stock="{{ $s['available'] }}">
                        @if ($s['available'] < $s['remaining'])<div class="form-text text-danger">{{ $s['available'] > 0 ? __('Only :v1 in stock.', ['v1' => $s['available']]) : __('Out of stock.') }}</div>@endif
                    @endif</td>
            </tr>
        @endforeach</tbody></table></div>
    @php $dispenseErrors = collect($errors->getBag('default')->toArray())->filter(fn ($m, $k) => $k === 'pharmacy' || str_starts_with($k, 'lines'))->flatten()->unique(); @endphp
    @if ($dispenseErrors->isNotEmpty())<div class="alert alert-danger m-3 mb-0" role="alert"><strong>{{ __('Nothing was dispensed.') }}</strong><ul class="mb-0 mt-1">@foreach ($dispenseErrors as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
    @if ($canDispense && $rx->isFinal() && $anyOpen)
        <div class="card-body"><label class="form-label" for="notes">{{ __('Notes (optional)') }}</label><input id="notes" name="notes" maxlength="1000" value="{{ old('notes') }}" class="form-control"></div>
        <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>{{ __('Confirm dispensing') }}</button></div>
    @endif
</form>

<h2 class="h6 text-uppercase text-muted mb-2">{{ __('Dispensing history') }}</h2>
@forelse ($dispensings as $d)
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between gap-2">
            <span>{{ format_date($d->dispensed_on) }} · {{ $d->user?->name ?? '—' }}</span>
            <span>@if ($d->invoice)<a href="{{ route('invoices.show', $d->invoice) }}" class="badge bg-success text-decoration-none">{{ __('Billed') }} {{ $d->invoice->invoice_number }}</a>@else<span class="badge bg-warning text-dark">{{ __('Not billed') }}</span>@endif</span>
        </div>
        <div class="table-responsive ph-stack"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Medicine') }}</th><th>{{ __('Batch') }}</th><th>{{ __('Expiry') }}</th><th class="text-end">{{ __('Quantity') }}</th><th class="text-end">{{ __('Price') }}</th></tr></thead>
            <tbody>@foreach ($d->lines as $l)
                <tr><td class="ph-name">{{ $l->drug }}</td>
                    <td data-label="{{ __('Batch') }}">@forelse ($l->batches as $b){{ $b->batch_no ?? '—' }}@if (! $loop->last), @endif @empty — @endforelse</td>
                    <td data-label="{{ __('Expiry') }}">@forelse ($l->batches as $b){{ $b->expiry_date ? format_date($b->expiry_date) : '—' }}@if (! $loop->last), @endif @empty — @endforelse</td>
                    <td class="text-end" data-label="{{ __('Quantity') }}">{{ $l->quantity }}</td><td class="text-end" data-label="{{ __('Price') }}">{{ money($l->quantity * (float) $l->unit_price) }}</td></tr>
            @endforeach</tbody></table></div>
        @if ($d->notes)<div class="card-body small text-muted">{{ $d->notes }}</div>@endif
        @if (! $d->invoice && $canBill)
            <form method="POST" action="{{ route('pharmacy.bill', $d) }}" class="card-footer row g-2 align-items-end" novalidate data-loading-form>
                @csrf
                <div class="col-12 col-md-3"><label class="form-label small mb-0" for="amt-{{ $d->id }}">{{ __('Payment now (optional)') }}</label><input id="amt-{{ $d->id }}" type="number" min="0" step="0.01" name="pay_amount" class="form-control form-control-sm" value="{{ old('pay_amount') }}"></div>
                <div class="col-6 col-md-3"><label class="form-label small mb-0" for="mode-{{ $d->id }}">{{ __('Mode') }}</label><select id="mode-{{ $d->id }}" name="pay_mode" class="form-select form-select-sm"><option value="">—</option>@foreach ($modes as $k => $label)<option value="{{ $k }}" @selected(old('pay_mode') === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-6 col-md-3"><label class="form-label small mb-0" for="ref-{{ $d->id }}">{{ __('Reference') }}</label><input id="ref-{{ $d->id }}" name="pay_reference" class="form-control form-control-sm" value="{{ old('pay_reference') }}"></div>
                <div class="col-12 col-md-3 text-md-end"><button class="btn btn-success btn-sm w-100"><i class="bi bi-receipt me-1"></i>{{ __('Bill :v1', ['v1' => money($d->total())]) }}</button></div>
                @error('pay_amount')<div class="text-danger small">{{ $message }}</div>@enderror @error('pay_mode')<div class="text-danger small">{{ $message }}</div>@enderror @error('pay_reference')<div class="text-danger small">{{ $message }}</div>@enderror @error('billing')<div class="text-danger small">{{ $message }}</div>@enderror
            </form>
        @endif
    </div>
@empty
    <div class="card"><div class="card-body">@include('partials.empty', ['icon' => 'bi-capsule-pill', 'text' => __('Nothing has been dispensed on this prescription yet.')])</div></div>
@endforelse
@endsection
