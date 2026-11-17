@php $clinic = $site->name(); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" {!! app(\App\Services\ThemeService::class)->htmlAttributeString() !!}><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    @include('website.partials.theme-head')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/site.css') }}?v={{ filemtime(public_path('css/site.css')) }}" rel="stylesheet">
    @include('partials.i18n-head')
    @include('website.partials.theme-style')
</head>
<body class="portal">
<main class="portal-login">
    <div style="position:absolute;top:14px;right:14px">@include('partials.locale-switcher-site')</div>
    <div class="form-card">
        <div style="display:flex;justify-content:center;margin-bottom:22px">@include('website.partials.logo')</div>
        <h1 style="font-size:2rem;text-align:center">{{ __('Patient sign in') }}</h1>
        <p class="sub" style="text-align:center">{{ __('See your visits, treatment details, bills and payments.') }}</p>
        @if (session('info'))<div class="flash-box"><i class="bi bi-info-circle-fill"></i>{{ session('info') }}</div>@endif
        <form method="POST" action="{{ route('portal.login.store') }}" novalidate>
            @csrf
            <div class="fgrid one">
                <div class="field"><label for="uhid">{{ __('Your UHID') }}</label><input class="input @error('uhid') err @enderror" id="uhid" name="uhid" value="{{ old('uhid') }}" autocomplete="username" autocapitalize="characters" placeholder="{{ __('Printed on your bill') }}" required autofocus>
                    @error('uhid')<div class="err-msg" role="alert">{{ $message }}</div>@enderror</div>
                <div class="field"><label for="password">{{ __('Password') }}</label><input class="input" id="password" name="password" type="password" autocomplete="current-password" required></div>
            </div>
            <button class="btn btn-gold btn-block" style="margin-top:22px">{{ __('Sign in') }}</button>
        </form>
        <p class="form-note" style="justify-content:center"><i class="bi bi-lock-fill"></i>{{ __('No password yet? Ask the front desk to give you portal access.') }}</p>
        <p style="text-align:center;margin-top:10px"><a href="{{ route('home') }}" style="color:var(--teal-700);font-weight:600;text-decoration:none">&larr; {{ __('Back to the website') }}</a></p>
    </div>
</main>
</body></html>
