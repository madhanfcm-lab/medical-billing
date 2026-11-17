@extends('portal.layout')
@section('title', 'Visit on '.format_date($visit->visit_date))
@section('content')
<p class="portal-back"><a href="{{ route('portal.visits') }}"><i class="bi bi-arrow-left"></i> {{ __('All visits') }}</a></p>
<h1 class="portal-h">{{ __('Visit on :v1', ['v1' => format_date($visit->visit_date)]) }}</h1>
<p class="portal-sub">{{ __('With :v1', ['v1' => $visit->doctor->name ?? 'the clinic']) }}</p>
<div class="pdetail">
    @foreach (['chief_complaint' => 'Reason for visit', 'diagnosis' => 'Diagnosis', 'treatment_given' => 'Treatment given'] as $field => $label)
        <div class="drow"><div class="k">{{ $label }}</div><div class="v">{!! $visit->$field ? nl2br(e($visit->$field)) : '<span class="muted">Not recorded</span>' !!}</div></div>
    @endforeach
</div>
@if ($invoices->isNotEmpty())
    <div class="portal-head" style="margin-top:28px"><h2>{{ __('Bill for this visit') }}</h2></div>
    @foreach ($invoices as $i)<a class="prow" href="{{ route('portal.bill', $i->id) }}"><div><b>{{ $i->invoice_number }}</b><span>{{ __(':v1 · paid :v2', ['v1' => money($i->grand_total), 'v2' => money($i->paid_amount)]) }}</span></div><span class="badge-s {{ $i->isCancelled() ? 'x' : ((float) $i->balance_amount > 0 ? 'w' : 'g') }}">{{ $i->status->label() }}</span></a>@endforeach
@endif
<p class="notice" style="margin-top:28px">{{ __('For questions about your treatment, please speak to your dentist at the clinic.') }}</p>
@endsection
