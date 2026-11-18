@extends('marketing.layout')
@section('title', 'Contact')
@section('description', 'How to reach '.config('product.name').'.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'Contact', 'heading' => 'Get in touch'])
<section class="section"><div class="wrap narrow">
    @if ($contact)
        <dl class="defs contact">
            @foreach ($contact as $label => $value)
                <div><dt>{{ $label }}</dt><dd>
                    @if ($label === 'Email')<a href="mailto:{{ $value }}">{{ $value }}</a>
                    @elseif ($label === 'Phone')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}">{{ $value }}</a>
                    @elseif ($label === 'WhatsApp')<a href="https://wa.me/{{ preg_replace('/\D/', '', $value) }}" rel="noopener noreferrer">{{ $value }}</a>
                    @else<span style="white-space:pre-line">{{ $value }}</span>@endif
                </dd></div>
            @endforeach
        </dl>
    @else
        <div class="notice">Contact details have not been published yet. The quickest way to reach us is the demo request form.</div>
    @endif
    @if ($social)
        <p>Find us on: @foreach ($social as $label => $url)<a href="{{ $url }}" rel="noopener noreferrer" target="_blank">{{ $label }}</a>@if (! $loop->last), @endif @endforeach</p>
    @endif
    <p><a class="btn btn-primary" href="{{ route('marketing.demo') }}">Book a Demo</a></p>
</div></section>
@endsection
