@extends('marketing.layout')
@section('title', 'Features')
@section('description', 'Every part of the clinic management platform: patients, appointments, consultation, prescriptions, pharmacy, investigations, billing, HR and reports.')
@section('content')
@php
    $groups = $page->rows('groups');
    $slug = fn ($t) => \Illuminate\Support\Str::slug($t);
    $iconFor = function (string $t) {
        $t = strtolower($t);
        foreach (['patient' => 'user-round', 'appointment' => 'calendar-clock', 'consultation' => 'stethoscope', 'prescription' => 'scroll-text', 'pharmacy' => 'pill', 'investigation' => 'flask-conical', 'billing' => 'receipt', 'follow' => 'bell', 'hr' => 'users', 'report' => 'chart-column', 'branch' => 'building-2'] as $k => $i) {
            if (str_contains($t, $k)) { return $i; }
        }
        return 'layers';
    };
@endphp
@include('marketing.partials.head', ['crumb' => 'Features', 'eyebrow' => 'Features', 'heading' => e($page->t('intro.heading')), 'lead' => $page->t('intro.text')])
<section class="subnav-wrap"><div class="wrap"><nav class="chips" aria-label="Features on this page">@foreach ($groups as $g)<a href="#{{ $slug($g[0]) }}">{{ $g[0] }}</a>@endforeach</nav></div></section>
<section class="section">
    <div class="wrap">
        @foreach ($groups as $i => $g)
            @php [$title, $does, $problem, $how, $benefit] = array_pad($g, 5, ''); @endphp
            <article class="feature-block" id="{{ $slug($title) }}">
                <div class="fb-head"><div class="chip">@include('marketing.partials.ic', ['n' => $iconFor($title), 'size' => 24])</div><h2>{{ $title }}</h2><p class="lead">{{ $does }}</p></div>
                <dl class="fb-facts">
                    <div><dt>The problem it solves</dt><dd>{{ $problem }}</dd></div>
                    <div><dt>How a clinic uses it</dt><dd>{{ $how }}</dd></div>
                    <div><dt>The practical benefit</dt><dd>{{ $benefit }}</dd></div>
                </dl>
            </article>
        @endforeach
        <p class="notice-soft" role="note">{{ $page->t('limits.text') }}</p>
    </div>
</section>
@include('marketing.partials.cta')
@endsection
