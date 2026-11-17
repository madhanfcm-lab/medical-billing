@extends('website.layout')
@section('title', 'Our dentists | '.$clinic)
@section('description', 'Meet the dentists at '.$clinic.' in '.$site->text('location').'.')
@php $doctors = $site->doctors(); @endphp
@section('content')
@include('website.partials.page-hero', ['current' => 'Our team', 'heading' => __('Meet <span class="serif">our dentists</span>'), 'lead' => 'The people who will examine you, explain your options and look after your treatment.'])
<h2 class="sr-only">{{ __('Our dentists') }}</h2>
<section class="section ivory">
    <div class="wrap">
        @if ($doctors->isEmpty())
            <p style="text-align:center;color:var(--muted)">{{ __('Our team page is being prepared.') }}@if ($phone) {{ __('Please call us on') }} <a href="tel:+{{ $phoneDigits }}">{{ $phone }}</a>.@endif</p>
        @else
            <div class="team {{ $doctors->count() < 3 ? 'few' : '' }}">@foreach ($doctors as $i => $d)@include('website.partials.doctor-card', ['d' => $d, 'i' => $i, 'full' => true])@endforeach</div>
        @endif
    </div>
</section>
@include('website.partials.enquiry-section')
@endsection
