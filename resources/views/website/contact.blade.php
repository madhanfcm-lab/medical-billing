@extends('website.layout')
@section('title', 'Contact & locations | '.$clinic)
@section('description', 'Find '.$clinic.' in '.$site->text('location').': addresses, phone numbers, opening hours and directions.')
@section('content')
@include('website.partials.page-hero', ['current' => 'Contact', 'heading' => __('Visit us, <span class="serif">or get in touch</span>'), 'lead' => 'Call, message us on WhatsApp, or send an enquiry and we will ring you back.'])
<h2 class="sr-only">{{ __('Our branches') }}</h2>
<section class="section ivory">
    <div class="wrap">
        @if (count($cards))@include('website.partials.branch-tabs')@else<p style="text-align:center;color:var(--muted)">@if ($phone){{ __('Call us on') }} <a href="tel:+{{ $phoneDigits }}">{{ $phone }}</a>.@else {{ __('Our contact details are being updated.') }}@endif</p>@endif
    </div>
</section>
@include('website.partials.enquiry-section')
@endsection
