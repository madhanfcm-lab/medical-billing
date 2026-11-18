@php($code = 404)@php($title = 'We could not find that page')@php($text = 'The page may have moved or the address may be mistyped. You will find our treatments, doctors and contact details on the home page.')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="light" data-glass="on" data-gz="header mbar badges tabs modals" data-motion="full"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $code }} | {{ config('app.name') }}</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16x16.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
<link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
@include('website.partials.theme-head')
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="{{ asset('css/site.css') }}" rel="stylesheet">
    @include('website.partials.theme-style')</head>
<body><div style="position:absolute;top:14px;right:14px">@include('website.partials.theme-switch')</div><main class="err-page"><div>
<div style="display:flex;justify-content:center;margin-bottom:28px">@include('website.partials.logo', ['clinic' => config('app.name')])</div>
<h1>{{ $code }}</h1><h2 style="font-size:1.8rem">{{ $title }}</h2><p>{{ $text }}</p>
<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap"><a href="{{ url('/') }}" class="btn btn-gold">{{ __('Home') }}</a><a href="{{ url('/treatments') }}" class="btn btn-line">{{ __('Treatments') }}</a><a href="{{ url('/book') }}" class="btn btn-line">{{ __('Book an appointment') }}</a></div></div></main></body></html>
