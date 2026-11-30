@extends('marketing.layout')
@section('title', 'Pricing')
@section('description', 'How pricing works for the Clinic Management Platform, and how to request a quotation for your clinic.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Pricing', 'eyebrow' => 'Pricing', 'heading' => 'Priced for <em>your</em> clinic, confirmed by quotation.', 'lead' => 'Clinics differ in size and in the number of branches they run. We confirm the price for yours in a written quotation, with no obligation.'])
<section class="section">
    <div class="wrap">
        @include('marketing.partials.flash')
        @if ($plans->isNotEmpty())
            <div class="alert alert-info"><strong>Indicative plans.</strong> Amounts are indicative and confirmed in your quotation. No subscription is created from this page.</div>
            <div class="price-grid">
                @foreach ($plans as $p)
                    <article class="price {{ $p->highlight ? 'hl' : '' }}">
                        @if ($p->highlight)<span class="badge">Recommended</span>@endif
                        <h2 style="font:600 1.1rem var(--sans)">{{ $p->name }}</h2>
                        <p class="muted" style="margin:0">{{ $p->description }}</p>
                        <p class="amount">{{ $p->price }}</p><p class="per">{{ $p->period }}</p>
                        <ul class="ticks">@foreach ((array) $p->features as $f)<li>{{ $f }}</li>@endforeach</ul>
                        <a class="btn {{ $p->highlight ? 'btn-primary' : 'btn-ghost' }}" href="{{ route('marketing.pricing.quote', ['plan' => $p->name]) }}">Request a Quotation</a>
                        @if ($p->demo_amount > 0)<a class="link-arrow" style="margin-top:14px;font-size:.9rem;text-align:center" href="{{ route('marketing.checkout', ['plan' => $p->slug]) }}">Try the demo checkout</a>@endif
                    </article>
                @endforeach
            </div>
            @if (count($matrix))
            <div class="table-wrap" tabindex="0" role="region" aria-label="Plan comparison" style="margin-bottom:64px">
                <table class="compare">
                    <thead><tr><th scope="col">Feature</th>@foreach ($plans as $p)<th scope="col">{{ $p->name }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($matrix as $row)<tr><th scope="row" style="font-weight:500">{{ $row['feature'] }}</th>@foreach ($row['in'] as $in)<td>@if ($in)<span class="yes" aria-label="Included">✓</span>@else<span class="no" aria-label="Not included">–</span>@endif</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
            @endif
        @endif
        <div class="two-col">
            <div>
                <p class="eyebrow">How pricing works</p>
                <h2>Simple to understand, specific to you</h2>
                <dl class="dlist" style="grid-template-columns:1fr;margin-top:32px">
                    <div><dt>Based on your branches</dt><dd>The platform is licensed by the number of branches you run. Staff, patients and records are not charged per head.</dd></div>
                    <div><dt>The whole platform</dt><dd>Appointments, patient records, billing and payments, inventory, staff and payroll, reports and the patient portal.</dd></div>
                    <div><dt>A written quotation</dt><dd>Tell us your clinic type and how many branches you run, and we reply with a quotation that confirms price, GST and payment terms.</dd></div>
                    <div><dt>See it first</dt><dd>You can request a demonstration before deciding anything.</dd></div>
                </dl>
            </div>
            <aside class="quote-card">
                <h2>Get your quotation</h2>
                <p class="muted">It takes a minute. Tell us about your clinic and we will respond with a price for your branches.</p>
                <div class="hero-actions" style="margin-top:1.4rem"><a class="btn btn-primary btn-lg" href="{{ route('marketing.pricing.quote') }}">Request a Quotation</a><a class="btn btn-ghost btn-lg" href="{{ route('marketing.demo') }}">Request a Demo</a></div>
            </aside>
        </div>
    </div>
</section>
@endsection
