@extends('marketing.layout')
@section('title', 'Clinic management software')
@section('description', config('product.tagline'))
@section('content')
<section class="hero">
    <div class="wrap hero-grid">
        <div>
            <p class="eyebrow">For clinics in India</p>
            <h1>Run the front desk, the billing and the books from one place.</h1>
            <p class="lead">{{ config('product.name') }} brings appointments, bills, payments and instalments, inventory, expenses, payroll and patient records together, for single clinics and multi-branch groups.</p>
            <div class="hero-actions">
                <a class="btn btn-primary btn-lg" href="{{ route('marketing.demo') }}">Book a Demo</a>
                <a class="btn btn-ghost btn-lg" href="{{ route('marketing.features') }}">See the features</a>
            </div>
            <p class="fineprint">A tool for clinics, not a hospital management system. <a href="{{ route('marketing.faq') }}">Read what it does and does not cover.</a></p>
        </div>
        <div class="hero-art" aria-hidden="true">
            <svg viewBox="0 0 520 380" role="presentation" focusable="false">
                <defs><linearGradient id="g1" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--brand)" stop-opacity=".95"/><stop offset="1" stop-color="var(--brand)" stop-opacity=".55"/></linearGradient></defs>
                <rect x="14" y="14" width="492" height="352" rx="22" class="art-card"/>
                <rect x="14" y="14" width="492" height="46" rx="22" class="art-bar"/>
                <circle cx="44" cy="37" r="6" class="art-dot"/><circle cx="64" cy="37" r="6" class="art-dot"/><circle cx="84" cy="37" r="6" class="art-dot"/>
                <rect x="36" y="84" width="120" height="256" rx="14" class="art-side"/>
                <rect x="50" y="102" width="70" height="10" rx="5" class="art-line"/><rect x="50" y="128" width="88" height="10" rx="5" class="art-line"/><rect x="50" y="154" width="60" height="10" rx="5" class="art-line"/><rect x="50" y="180" width="80" height="10" rx="5" class="art-line"/>
                <rect x="176" y="84" width="140" height="78" rx="14" class="art-tile"/><rect x="330" y="84" width="140" height="78" rx="14" class="art-tile"/>
                <rect x="192" y="104" width="64" height="10" rx="5" class="art-line"/><rect x="192" y="126" width="90" height="16" rx="6" fill="url(#g1)"/>
                <rect x="346" y="104" width="64" height="10" rx="5" class="art-line"/><rect x="346" y="126" width="70" height="16" rx="6" fill="url(#g1)"/>
                <rect x="176" y="180" width="294" height="160" rx="14" class="art-tile"/>
                <rect x="204" y="270" width="26" height="46" rx="6" fill="url(#g1)"/><rect x="246" y="244" width="26" height="72" rx="6" fill="url(#g1)"/><rect x="288" y="228" width="26" height="88" rx="6" fill="url(#g1)"/><rect x="330" y="256" width="26" height="60" rx="6" fill="url(#g1)"/><rect x="372" y="214" width="26" height="102" rx="6" fill="url(#g1)"/><rect x="414" y="238" width="26" height="78" rx="6" fill="url(#g1)"/>
            </svg>
            <p class="art-note">Illustration, not a screenshot.</p>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <h2 class="section-title">What it does for the clinic</h2>
        <p class="section-lead">The everyday work of a clinic, in one system.</p>
        <div class="grid grid-3">
            @foreach ($features as $f)
                <article class="card feature">@include('marketing.partials.icon', ['name' => $f['icon']])<h3>{{ $f['title'] }}</h3><p>{{ $f['text'] }}</p></article>
            @endforeach
        </div>
        <p class="center"><a class="link-arrow" href="{{ route('marketing.features') }}">All features</a></p>
    </div>
</section>

<section class="section alt">
    <div class="wrap">
        <h2 class="section-title">Built around your specialty</h2>
        <p class="section-lead">Each specialty has a consultation template. Some go much deeper than others, and we say so.</p>
        <ul class="chips">
            @foreach ($specialties as $s)<li>{{ $s['label'] }}</li>@endforeach
        </ul>
        <p class="center"><a class="link-arrow" href="{{ route('marketing.specialties') }}">How deep each specialty goes</a></p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <h2 class="section-title">Getting started</h2>
        <ol class="steps">
            @foreach ($steps as $i => $s)<li><span class="num" aria-hidden="true">{{ $i + 1 }}</span><div><h3>{{ $s['title'] }}</h3><p>{{ $s['text'] }}</p></div></li>@endforeach
        </ol>
    </div>
</section>
@include('marketing.partials.cta')
@endsection
