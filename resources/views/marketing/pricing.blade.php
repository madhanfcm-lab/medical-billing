@extends('marketing.layout')
@section('title', 'Pricing')
@section('description', 'Starter, Professional, Growth and Enterprise plans for the clinic management platform, with the branch, user and support limits of each.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Pricing', 'eyebrow' => 'Pricing', 'heading' => e($page->t('heading')), 'lead' => $page->t('intro')])
<section class="section">
    <div class="wrap">
        @include('marketing.partials.flash')
        @if ($plans->isNotEmpty())
            <div class="price-grid">
                @foreach ($plans as $p)
                    <article class="price {{ $p->highlight ? 'hl' : '' }}">
                        @if ($p->highlight)<span class="badge">Recommended</span>@endif
                        <h2 style="font:600 1.1rem var(--sans)">{{ $p->name }}</h2>
                        <p class="muted" style="margin:0">{{ $p->description }}</p>
                        <p class="amount">{{ $p->price }}</p><p class="per">{{ $p->period }}</p>
                        <dl class="limits">
                            @if ($p->branch_limit)<div><dt>Branches</dt><dd>{{ $p->branch_limit }}</dd></div>@endif
                            @if ($p->user_limit)<div><dt>Users</dt><dd>{{ $p->user_limit }}</dd></div>@endif
                            @if ($p->support)<div><dt>Support</dt><dd>{{ $p->support }}</dd></div>@endif
                        </dl>
                        <a class="btn {{ $p->highlight ? 'btn-primary' : 'btn-ghost' }}" href="{{ route('marketing.pricing.quote', ['plan' => $p->name]) }}">Discuss pricing</a>
                    </article>
                @endforeach
            </div>
            @if (count($matrix))
            <h2 class="h-compare">Included in every plan</h2>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Plan comparison" style="margin-bottom:64px">
                <table class="compare">
                    <thead><tr><th scope="col">Feature</th>@foreach ($plans as $p)<th scope="col">{{ $p->name }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($matrix as $row)<tr><th scope="row" style="font-weight:500">{{ $row['feature'] }}</th>@foreach ($row['in'] as $in)<td>@if ($in)<span class="yes" aria-label="Included">✓</span>@else<span class="no" aria-label="Not included">–</span>@endif</td>@endforeach</tr>@endforeach
                        <tr><th scope="row">Branches</th>@foreach ($plans as $p)<td>{{ $p->branch_limit ?: '—' }}</td>@endforeach</tr>
                        <tr><th scope="row">Staff users</th>@foreach ($plans as $p)<td>{{ $p->user_limit ?: '—' }}</td>@endforeach</tr>
                        <tr><th scope="row">Support</th>@foreach ($plans as $p)<td>{{ $p->support ?: '—' }}</td>@endforeach</tr>
                    </tbody>
                </table>
            </div>
            @endif
        @endif
        <div class="two-col">
            <div>
                <p class="eyebrow">How pricing works</p>
                <h2>Simple to understand, specific to you</h2>
                <dl class="dlist" style="grid-template-columns:1fr;margin-top:32px">
                    <div><dt>Based on your size</dt><dd>Plans differ by the number of branches, staff users and the support you need. Patients and records are not charged per head.</dd></div>
                    <div><dt>The whole platform</dt><dd>Every plan includes appointments, consultations, prescriptions, pharmacy, investigations, billing, staff and reports.</dd></div>
                    <div><dt>A written quotation</dt><dd>We confirm the price, GST and payment terms for your clinic in writing.</dd></div>
                    <div><dt>See it first</dt><dd>You can request a demonstration before deciding anything.</dd></div>
                </dl>
                <p class="notice-soft" role="note" style="margin-top:2rem">{{ $page->t('note') }}</p>
            </div>
            <aside class="quote-card">
                <h2>Discuss pricing</h2>
                <p class="muted">It takes a minute. Tell us about your clinic and we will respond with a quotation.</p>
                <div class="hero-actions" style="margin-top:1.4rem"><a class="btn btn-primary btn-lg" href="{{ route('marketing.pricing.quote') }}">Request a Quotation</a><a class="btn btn-ghost btn-lg" href="{{ route('marketing.demo') }}">Request a Demo</a><a class="btn btn-ghost btn-lg" href="{{ route('marketing.contact', ['topic' => 'sales']) }}">Contact Sales</a></div>
            </aside>
        </div>
    </div>
</section>
@endsection
