@extends('marketing.layout')
@section('title', 'About')
@section('description', 'Who we are, what we build and how we work.')
@section('content')
@php $img = $page->image('image'); @endphp
@include('marketing.partials.head', ['crumb' => 'About', 'eyebrow' => 'About us', 'heading' => e($page->t('heading')), 'lead' => $page->t('intro')])
<section class="section">
    <div class="wrap two-col">
        <div><p class="eyebrow">Vision</p><p class="statement" style="font-size:clamp(1.6rem,3vw,2.4rem)">{{ $page->t('vision') }}</p></div>
        <div><p class="eyebrow">Mission</p><p class="statement" style="font-size:clamp(1.6rem,3vw,2.4rem)">{{ $page->t('mission') }}</p></div>
    </div>
</section>
<section class="section alt">
    <div class="wrap split">
        <div class="split-copy">
            <p class="eyebrow">What we build</p>
            <h2>One product, built properly</h2>
            <p>Our product is the <a href="{{ route('marketing.products.show', 'clinic-management') }}">Clinic Management Platform</a>: appointments, consultations, prescriptions, pharmacy, investigations, billing, staff and reports for outpatient clinics and multi-branch clinic groups.</p>
            <a class="link-arrow" href="{{ route('marketing.features') }}">See the features</a>
        </div>
        @if ($img)<figure class="frame"><img src="{{ $img->url() }}" width="{{ $img->width }}" height="{{ $img->height }}" alt="{{ $img->alt }}" loading="lazy"></figure>
        @else @include('marketing.partials.frame', ['shot' => 'dashboard', 'label' => 'Dashboard', 'alt' => 'The clinic dashboard']) @endif
    </div>
</section>
<section class="section">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">How we work</p><h2>Principles behind the software</h2></div>
        <dl class="dlist">@foreach ($page->rows('principles') as [$t, $x])<div><dt>{{ $t }}</dt><dd>{{ $x ?? '' }}</dd></div>@endforeach</dl>
    </div>
</section>
@include('marketing.partials.cta')
@endsection
