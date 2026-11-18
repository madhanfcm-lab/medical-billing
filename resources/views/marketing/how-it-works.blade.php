@extends('marketing.layout')
@section('title', 'How it works')
@section('description', 'How a clinic gets started: sign up or request a demo, set up the clinic, choose a specialty and invite staff.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'How it works', 'heading' => 'From first conversation to first appointment', 'lead' => 'Four steps to get a clinic running.'])
<section class="section"><div class="wrap narrow">
    <ol class="steps">
        @foreach ($steps as $i => $s)<li><span class="num" aria-hidden="true">{{ $i + 1 }}</span><div><h2 class="h3">{{ $s['title'] }}</h2><p>{{ $s['text'] }}</p></div></li>@endforeach
    </ol>
</div></section>
@include('marketing.partials.cta')
@endsection
