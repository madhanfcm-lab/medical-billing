@php
    use App\Marketing\Site;
    $brand = Site::name();
    $pageTitle = html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES);
    $fullTitle = $pageTitle !== '' ? $pageTitle.' | '.$brand : $brand.' – '.(Site::tagline() ?: 'Business software');
    $description = html_entity_decode(trim($__env->yieldContent('description')), ENT_QUOTES) ?: Site::tagline();
    $canonical = url()->current();
    $nav = [['marketing.products', 'Products'], ['marketing.solutions', 'Solutions'], ['marketing.pricing', 'Pricing'], ['marketing.about', 'About'], ['marketing.faq', 'FAQ'], ['marketing.contact', 'Contact']];
    $contact = Site::contact();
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
<meta property="og:site_name" content="{{ $brand }}">
<meta property="og:title" content="{{ $fullTitle }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ route('marketing.icon') }}">
<meta name="twitter:card" content="summary">
<meta name="color-scheme" content="light dark">
<link rel="icon" type="image/svg+xml" href="{{ route('marketing.icon') }}">
<script>
(function () {
    var t = 'light';
    try { t = localStorage.getItem('mk-theme') || 'light'; } catch (e) {}
    document.documentElement.setAttribute('data-theme', t === 'dark' ? 'dark' : 'light');
    document.documentElement.classList.add('js');
})();
</script>
<style>:root { --brand: {{ Site::color() }}; --accent: {{ Site::accent() }}; }</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Instrument+Serif:ital@0;1&display=swap">
<link rel="stylesheet" href="{{ asset('css/marketing.css') }}?v=4">
@stack('head')
</head>
<body>
<a class="skip-link" href="#main">Skip to main content</a>
<header class="site-header">
    <div class="wrap bar">
        <a class="brand" href="{{ route('marketing.home') }}" aria-label="{{ $brand }} home">
            <img src="{{ route('marketing.icon') }}" width="32" height="32" alt="">
            <span>{{ $brand }}</span>
        </a>
        <nav class="site-nav" id="siteNav" aria-label="Main">
            <ul>
                @foreach ($nav as [$route, $label])
                    <li><a href="{{ route($route) }}" @if (request()->routeIs($route) || ($route === 'marketing.products' && request()->routeIs('marketing.products.*'))) aria-current="page" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
            <div class="nav-actions">
                <a class="nav-link" href="{{ route('marketing.contact', ['topic' => 'sales']) }}">Contact Sales</a>
                <a class="btn btn-primary" href="{{ route('marketing.demo') }}">Request a Demo</a>
            </div>
        </nav>
        <button type="button" class="theme-toggle" id="themeToggle" aria-label="Switch between light and dark" aria-pressed="false">
            <svg class="i-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z" fill="currentColor"/></svg>
            <svg class="i-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="4.2" fill="currentColor"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
        <button type="button" class="nav-toggle" id="navToggle" aria-expanded="false" aria-controls="siteNav"><span class="sr-only">Menu</span><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
    </div>
</header>

<main id="main" tabindex="-1">
@yield('content')
</main>

<footer class="site-footer">
    <div class="wrap foot-grid">
        <div>
            <a class="brand" href="{{ route('marketing.home') }}"><img src="{{ route('marketing.icon') }}" width="28" height="28" alt=""><span>{{ $brand }}</span></a>
            @if (Site::tagline())<p class="muted">{{ Site::tagline() }}</p>@endif
            @if ($contact)
                <ul class="contact-list">
                    @foreach ($contact as $label => $value)<li><span class="muted">{{ $label }}:</span> {{ $value }}</li>@endforeach
                </ul>
            @endif
        </div>
        <nav aria-label="Products">
            <h2 class="foot-h">Products</h2>
            <ul>
                @foreach (\App\Models\MarketingProduct::query()->shown()->get() as $p)
                    <li><a href="{{ route('marketing.products.show', $p->slug) }}">{{ $p->name }}</a></li>
                @endforeach
                <li><a href="{{ route('marketing.pricing') }}">Pricing</a></li>
            </ul>
        </nav>
        <nav aria-label="Company">
            <h2 class="foot-h">Company</h2>
            <ul>
                <li><a href="{{ route('marketing.about') }}">About</a></li>
                <li><a href="{{ route('marketing.solutions') }}">Solutions</a></li>
                <li><a href="{{ route('marketing.faq') }}">FAQ</a></li>
                <li><a href="{{ route('marketing.contact') }}">Contact</a></li>
                <li><a href="{{ route('marketing.demo') }}">Request a Demo</a></li>
                <li><a href="{{ \App\Support\Hosts::enforced() ? \App\Support\Hosts::url(\App\Support\Hosts::APP, '/login') : route('login') }}">Customer log in</a></li>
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
        <span>&copy; {{ date('Y') }} {{ Site::get('company.legal_name') ?: $brand }}. All rights reserved.</span>
    </div>
</footer>
<script src="{{ asset('js/marketing.js') }}?v=3" defer></script>
@stack('scripts')
</body>
</html>
