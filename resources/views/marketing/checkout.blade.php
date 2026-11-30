@extends('marketing.layout')
@section('title', 'Demo checkout')
@section('description', 'A demonstration checkout. No payment is taken.')
@push('head')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
<div class="demo-banner" role="note">DEMONSTRATION ONLY: this is a simulated checkout. No payment will be taken and nothing will be purchased.</div>
@include('marketing.partials.head', ['eyebrow' => 'Demo checkout', 'heading' => 'Checkout <em>demonstration.</em>', 'lead' => 'See how a checkout would look. Choose a simulated result below.'])
<section class="section"><div class="wrap"><div class="form-card checkout">
    <h2 class="h3" style="font-size:1.3rem">Order summary</h2>
    <div class="summary-row"><span>Plan</span><span>{{ $checkout['plan_name'] }}</span></div>
    <div class="summary-row"><span>Reference</span><span>{{ $checkout['reference'] }}</span></div>
    <div class="summary-row total"><span>Sample amount</span><span>₹{{ number_format($checkout['amount']) }}</span></div>
    <p class="fineprint">The amount is a sample figure. No card or bank details are asked for and none are stored.</p>
    <form method="post" action="{{ route('marketing.checkout.pay') }}" class="pay-actions">
        @csrf
        <button type="submit" name="outcome" value="success" class="btn btn-primary btn-lg">Simulate successful payment</button>
        <button type="submit" name="outcome" value="failure" class="btn btn-ghost btn-lg">Simulate failed payment</button>
    </form>
    <p class="center" style="margin:1.2rem 0 0"><a href="{{ route('marketing.pricing') }}">Back to pricing</a></p>
</div></div></section>
@endsection
