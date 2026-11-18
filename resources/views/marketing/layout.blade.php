@php
    use App\Support\Hosts;
    use App\Support\MarketingContent;
    $product = config('product.name');
    $pageTitle = trim($__env->yieldContent('title'));
    $fullTitle = $pageTitle !== '' ? $pageTitle.' | '.$product : $product;
    $description = trim($__env->yieldContent('description')) ?: config('product.tagline');
    $canonical = url()->current();
    $brand = MarketingContent::brandColor();
    $nav = [['marketing.features', 'Features'], ['marketing.specialties', 'Specialties'], ['marketing.pricing', 'Pricing'], ['marketing.how-it-works', 'How it works'], ['marketing.faq', 'FAQ'], ['marketing.about', 'About']];
    $social = MarketingContent::social();
@endphp
<!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $fullTitle }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $canonical }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $product }}">
<meta property="og:title" content="{{ $fullTitle }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta name="twitter:card" content="summary">
<meta name="color-scheme" content="light dark">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<script>
(function () {
    var t = 'light';
    try { t = localStorage.getItem('mk-theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); } catch (e) {}
    document.documentElement.setAttribute('data-theme', t === 'dark' ? 'dark' : 'light');
    document.documentElement.classList.add('js');
})();
</script>
<style>:root { --brand: {{ $brand }}; }</style>
<link rel="stylesheet" href="{{ asset('css/marketing.css') }}">
@stack('head')
</head>
<body>
<a class="skip-link" href="#main">Skip to main content</a>
<header class="site-header">
    <div class="wrap bar">
        <a class="brand" href="{{ route('marketing.home') }}" aria-label="{{ $product }} home">
            <svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true"><rect width="32" height="32" rx="9" fill="var(--brand)"/><path d="M16 8v16M8 16h16" stroke="#fff" stroke-width="3.4" stroke-linecap="round"/></svg>
            <span>{{ $product }}</span>
        </a>
        <button type="button" class="nav-toggle" id="navToggle" aria-expanded="false" aria-controls="siteNav"><span class="sr-only">Menu</span><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
        <nav class="site-nav" id="siteNav" aria-label="Main">
            <ul>
                @foreach ($nav as [$route, $label])
                    <li><a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
            <div class="nav-actions">
                <a class="link-login" href="{{ Hosts::url(Hosts::APP, '/login') }}">Log in</a>
                @if (config('clinic.allow_signup'))<a class="btn btn-ghost" href="{{ Hosts::url(Hosts::APP, '/start') }}">Sign up</a>@endif
                <a class="btn btn-primary" href="{{ route('marketing.demo') }}">Book a Demo</a>
            </div>
        </nav>
        <button type="button" class="theme-toggle" id="themeToggle" aria-label="Switch between light and dark" aria-pressed="false">
            <svg class="i-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z" fill="currentColor"/></svg>
            <svg class="i-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="4.2" fill="currentColor"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
    </div>
</header>

<main id="main" tabindex="-1">
@yield('content')
</main>

<footer class="site-footer">
    <div class="wrap foot-grid">
        <div>
            <a class="brand" href="{{ route('marketing.home') }}"><span>{{ $product }}</span></a>
            @if (config('product.tagline'))<p class="muted">{{ config('product.tagline') }}</p>@endif
            @if ($social)
                <ul class="social">@foreach ($social as $label => $url)<li><a href="{{ $url }}" rel="noopener noreferrer" target="_blank">{{ $label }}</a></li>@endforeach</ul>
            @endif
        </div>
        <nav aria-label="Product">
            <h2 class="foot-h">Product</h2>
            <ul>
                <li><a href="{{ route('marketing.features') }}">Features</a></li>
                <li><a href="{{ route('marketing.specialties') }}">Specialties</a></li>
                <li><a href="{{ route('marketing.pricing') }}">Pricing</a></li>
                <li><a href="{{ route('marketing.how-it-works') }}">How it works</a></li>
                <li><a href="{{ route('marketing.faq') }}">FAQ</a></li>
            </ul>
        </nav>
        <nav aria-label="Company">
            <h2 class="foot-h">Company</h2>
            <ul>
                <li><a href="{{ route('marketing.about') }}">About Us</a></li>
                <li><a href="{{ route('marketing.demo') }}">Book a Demo</a></li>
                <li><a href="{{ route('marketing.contact') }}">Contact</a></li>
                <li><a href="{{ Hosts::url(Hosts::APP, '/login') }}">Log in</a></li>
                @if (config('clinic.allow_signup'))<li><a href="{{ Hosts::url(Hosts::APP, '/start') }}">Sign up</a></li>@endif
            </ul>
        </nav>
        <nav aria-label="Legal">
            <h2 class="foot-h">Legal</h2>
            <ul>
                <li><a href="{{ route('marketing.privacy') }}">Privacy Policy</a></li>
                <li><a href="{{ route('marketing.terms') }}">Terms and Conditions</a></li>
            </ul>
        </nav>
    </div>
    <div class="wrap foot-base">
        <span>&copy; {{ date('Y') }} {{ config('product.legal_name') ?: $product }}</span>
    </div>
</footer>
<script src="{{ asset('js/marketing.js') }}" defer></script>
@stack('scripts')
</body>
</html>
