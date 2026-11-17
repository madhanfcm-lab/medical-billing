@extends('portal.layout')
@section('title', __('My records'))
@section('content')
<h1 class="portal-h">{{ __('Hello, :v1', ['v1' => \Illuminate\Support\Str::of($patient->name)->before(' ')]) }}</h1>
<p class="portal-sub">{{ __('UHID :v1', ['v1' => $patient->uhid]) }}</p>

<div class="portal-grid">
    <div class="pcard {{ (float) $balance > 0 ? 'due' : '' }}"><div class="k">{{ __('Amount due') }}</div><div class="v">{{ money($balance) }}</div><div class="s">{{ (float) $balance > 0 ? __('Please pay at the clinic.') : __('Nothing is due. Thank you.') }}</div></div>
    <div class="pcard"><div class="k">{{ __('Next appointment') }}</div>
        @if ($upcoming->isNotEmpty())@php $a = $upcoming->first(); @endphp<div class="v sm">{{ format_date($a->appointment_date) }}</div><div class="s">{{ \Illuminate\Support\Carbon::parse($a->appointment_time)->format('h:i A') }} · {{ $a->doctor->name ?? '' }} · {{ $a->status->label() }}</div>
        @else<div class="v sm">{{ __('None booked') }}</div><div class="s">{{ __('Call us to book your next visit.') }}</div>@endif</div>
    <div class="pcard"><div class="k">{{ __('Follow-up') }}</div>
        @if ($followUps->isNotEmpty())@php $f = $followUps->first(); @endphp<div class="v sm">{{ format_date($f->follow_up_date) }}</div><div class="s">{{ $f->reason }}</div>
        @else<div class="v sm">{{ __('None due') }}</div><div class="s">{{ __('Nothing is waiting.') }}</div>@endif</div>
</div>

<div class="portal-cols">
    <section>
        <div class="portal-head"><h2>{{ __('Recent visits') }}</h2><a href="{{ route('portal.visits') }}">{{ __('All visits') }}</a></div>
        @forelse ($visits as $v)
            <a class="prow" href="{{ route('portal.visit', $v->id) }}"><div><b>{{ format_date($v->visit_date) }}</b><span>{{ $v->doctor->name ?? '' }}@if ($v->treatment_given || $v->diagnosis) · {{ \Illuminate\Support\Str::limit($v->treatment_given ?: $v->diagnosis, 70) }}@endif</span></div><i class="bi bi-chevron-right"></i></a>
        @empty<p class="portal-empty">{{ __('No visits recorded yet.') }}</p>@endforelse
    </section>
    <section>
        <div class="portal-head"><h2>{{ __('Recent bills') }}</h2><a href="{{ route('portal.bills') }}">{{ __('All bills') }}</a></div>
        @forelse ($invoices as $i)
            <a class="prow" href="{{ route('portal.bill', $i->id) }}"><div><b>{{ $i->invoice_number }}</b><span>{{ format_date($i->invoice_date) }} · {{ money($i->grand_total) }}</span></div><span class="badge-s {{ $i->isCancelled() ? 'x' : ((float) $i->balance_amount > 0 ? 'w' : 'g') }}">{{ $i->status->label() }}</span></a>
        @empty<p class="portal-empty">{{ __('No bills yet.') }}</p>@endforelse
    </section>
</div>
@endsection
