@extends('marketing.layout')
@section('title', 'Demo checkout result')
@push('head')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
@php $ok = $result['outcome'] === 'success'; @endphp
<div class="demo-banner" role="note">DEMONSTRATION ONLY: no actual payment occurred. No money was charged and no subscription or invoice was created.</div>
<section class="section"><div class="wrap"><div class="form-card checkout center">
    <div class="result-icon {{ $ok ? 'ok' : 'bad' }}" aria-hidden="true">{{ $ok ? '✓' : '✕' }}</div>
    <h1 style="font-size:2.2rem">{{ $ok ? 'Simulated payment successful' : 'Simulated payment failed' }}</h1>
    <p class="muted">{{ $ok ? 'This is what a successful result would look like.' : 'This is what a failed result would look like. You can try again.' }}</p>
    <div style="text-align:left;margin:1.4rem 0">
        <div class="summary-row"><span>Plan</span><span>{{ $result['plan_name'] }}</span></div>
        <div class="summary-row"><span>Reference</span><span>{{ $result['reference'] }}</span></div>
        <div class="summary-row"><span>Sample amount</span><span>₹{{ number_format($result['amount']) }}</span></div>
        <div class="summary-row"><span>Money charged</span><span><strong>₹0, no actual payment occurred</strong></span></div>
    </div>
    <div class="pay-actions">
        @unless ($ok)<a class="btn btn-primary btn-lg" href="{{ route('marketing.checkout', ['plan' => $result['plan']]) }}">Try again</a>@endunless
        <a class="btn {{ $ok ? 'btn-primary' : 'btn-ghost' }} btn-lg" href="{{ route('marketing.pricing.quote', ['plan' => $result['plan_name']]) }}">Request a Quotation</a>
        <a class="btn btn-ghost btn-lg" href="{{ route('marketing.pricing') }}">Back to pricing</a>
    </div>
</div></div></section>
@endsection
