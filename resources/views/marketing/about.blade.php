@extends('marketing.layout')
@section('title', 'About')
@section('description', 'Who we are, what we build and how we work.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'About', 'eyebrow' => 'About us', 'heading' => 'We build software that earns its place in the <em>daily routine.</em>', 'lead' => 'A software product company building business management software for organisations that want fewer spreadsheets and more time for their people.'])
<section class="section">
    <div class="wrap two-col">
        <div><p class="eyebrow">Vision</p><p class="statement" style="font-size:clamp(1.6rem,3vw,2.4rem)">{{ \App\Marketing\Site::get('about.vision') }}</p></div>
        <div><p class="eyebrow">Mission</p><p class="statement" style="font-size:clamp(1.6rem,3vw,2.4rem)">{{ \App\Marketing\Site::get('about.mission') }}</p></div>
    </div>
</section>
<section class="section alt">
    <div class="wrap split">
        <div class="split-copy">
            <p class="eyebrow">What we build</p>
            <h2>One product, built properly</h2>
            <p>Our product is the <a href="{{ route('marketing.products.show', 'clinic-management') }}">Clinic Management Platform</a>: appointments, patient records, billing, payments, inventory, staff and reports for clinics and multi-branch clinic groups.</p>
            <a class="link-arrow" href="{{ route('marketing.products') }}">See the product</a>
        </div>
        @include('marketing.partials.frame', ['shot' => 'dashboard', 'label' => 'Dashboard', 'alt' => 'The clinic dashboard'])
    </div>
</section>
<section class="section">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">How we work</p><h2>Principles behind the software</h2></div>
        <dl class="dlist">
            @foreach ([['Accuracy first', 'Records and money must add up. Every screen is designed so they do.'], ['Honest about scope', 'We describe what the software does today, and nothing it does not.'], ['Respect for privacy', 'Each customer\'s data is kept separate and used only to run the product.'], ['Simple to adopt', 'Software should reduce work, not add training. Roles see only what they need.'], ['Tested changes', 'Changes are covered by automated tests so they do not break what already works.'], ['Built for the long term', 'Clear structure and careful migrations, so a clinic can rely on it year after year.']] as [$t, $x])
                <div><dt>{{ $t }}</dt><dd>{{ $x }}</dd></div>
            @endforeach
        </dl>
    </div>
</section>
@include('marketing.partials.cta')
@endsection
