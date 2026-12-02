@php
    $site = $site ?? new \App\Support\ClinicBrand(auth('patient')->user()?->patient?->organization_id);
    $clinic = $site->name();
    $account = auth('patient')->user();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="light" data-glass="on" data-gz="header mbar badges tabs modals" data-motion="full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    @include('partials.public.theme-head')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/site.css') }}?v={{ filemtime(public_path('css/site.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/themes.css') }}?v={{ filemtime(public_path('css/themes.css')) }}" rel="stylesheet">
    @include('partials.public.theme-style')
</head>
<body class="portal">
    @if (session('portal_viewer'))
        <div class="viewas"><div class="wrap"><span><i class="bi bi-eye-fill"></i> {{ __('Staff view: you are seeing this exactly as') }} <strong>{{ $account->patient->name }}</strong> {{ __('sees it.') }}</span>
            <form method="POST" action="{{ route('portal.exit-view') }}">@csrf<button class="btn btn-light btn-sm">{{ __('Back to the patient page') }}</button></form></div></div>
    @endif
    <header class="header"><div class="wrap">
        <a href="{{ route('portal.home') }}" class="brand" aria-label="{{ $clinic }}">@include('partials.public.logo')</a>
        <div style="margin-left:auto;order:2">@include('partials.public.theme-switch')</div>
        @if ($account)
            <nav class="portal-nav" aria-label="{{ __('Portal') }}">
                <a href="{{ route('portal.home') }}" @if (request()->routeIs('portal.home')) aria-current="page" @endif>{{ __('Overview') }}</a>
                <a href="{{ route('portal.visits') }}" @if (request()->routeIs('portal.visit*')) aria-current="page" @endif>{{ __('Visits & treatment') }}</a>
                <a href="{{ route('portal.bills') }}" @if (request()->routeIs('portal.bill*')) aria-current="page" @endif>{{ __('Bills & payments') }}</a>
                @unless (session('portal_viewer'))<a href="{{ route('portal.password') }}" @if (request()->routeIs('portal.password*')) aria-current="page" @endif>{{ __('Password') }}</a>@endunless
            </nav>
            @unless (session('portal_viewer'))<form method="POST" action="{{ route('portal.logout') }}">@csrf<button class="btn btn-line btn-sm"><i class="bi bi-box-arrow-right"></i>{{ __('Sign out') }}</button></form>@endunless
        @endif
    </div></header>
    <main class="portal-main"><div class="wrap">
        @if (session('success'))<div class="flash-box ok" role="status"><i class="bi bi-check-circle-fill"></i>{{ session('success') }}</div>@endif
        @if (session('info'))<div class="flash-box" role="status"><i class="bi bi-info-circle-fill"></i>{{ session('info') }}</div>@endif
        @yield('content')
    </div></main>
    <footer class="portal-foot"><div class="wrap">&copy; {{ date('Y') }} {{ $clinic }}. {{ __('Your records are private to you. If anything looks wrong, please call the clinic') }}{{ $site->phone() ? ' '.__('on').' '.$site->phone() : '' }}.</div></footer>
</body>
</html>
