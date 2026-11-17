@php
    $title = trim($__env->yieldContent('title')) ?: ($site->setting('site_seo_title') ?: 'Dental Clinic in '.$site->text('location').' | '.$clinic);
    $desc = trim($__env->yieldContent('description')) ?: ($site->setting('site_seo_description') ?: \Illuminate\Support\Str::limit(strip_tags($site->text('intro')), 155));
    $ogType = trim($__env->yieldContent('og_type')) ?: 'website';
    $robots = trim($__env->yieldContent('robots')) ?: 'index, follow, max-image-preview:large';
    $canonical = url(request()->path() === '/' ? '/' : request()->path());
    $og = trim($__env->yieldContent('og_image')) ?: ($site->heroImage() ?: (logo_url() ?: asset('images/harya_dental_logo.png')));
    $socials = array_filter(['instagram' => $site->setting('site_instagram'), 'facebook' => $site->setting('site_facebook'), 'youtube' => $site->setting('site_youtube')]);
    $hasPhotos = $site->photos()->isNotEmpty();
    $hasTeam = $site->doctors()->isNotEmpty();
    $nav = [
        ['route' => 'home', 'label' => __('Home'), 'on' => request()->routeIs('home')],
        ['route' => 'site.about', 'label' => __('About'), 'on' => request()->routeIs('site.about')],
        ['route' => 'site.treatments', 'label' => __('Treatments'), 'on' => request()->routeIs('site.treatment', 'site.treatments'), 'mega' => $site->treatments()->take(8)],
        ['route' => 'site.doctors', 'label' => __('Doctors'), 'on' => request()->routeIs('site.doctors', 'site.doctor')],
        ['route' => 'site.technology', 'label' => __('Technology'), 'on' => request()->routeIs('site.technology')],
        ['route' => 'site.resources', 'label' => __('Patient Resources'), 'on' => request()->routeIs('site.resources')],
        ['route' => 'site.blog', 'label' => __('Blog'), 'on' => request()->routeIs('site.blog', 'site.article')],
        $hasPhotos ? ['route' => 'site.gallery', 'label' => __('Gallery'), 'on' => request()->routeIs('site.gallery')] : null,
        ['route' => 'site.contact', 'label' => __('Contact'), 'on' => request()->routeIs('site.contact', 'site.location'), 'branches' => count($cards) > 1 ? $cards : null],
    ];
    $nav = array_values(array_filter($nav));
    $first = $cards[0] ?? null;
    $firstHours = $first['hours'][0] ?? null;
    $themeService = app(\App\Services\ThemeService::class);
    $theme = $themeService->settings();
    $themeAttrs = $themeService->htmlAttributes($theme);
    $themeColor = $themeService->tokens($theme, 'light')['--color-dark-surface'];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="no-js" data-theme="light" @foreach ($themeAttrs as $k => $v) {{ $k }}="{{ $v }}" @endforeach>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $desc }}">
    <meta name="theme-color" content="{{ $themeColor }}">
    <meta name="robots" content="{{ $robots }}">
    @if ($site->setting('site_google_verification'))<meta name="google-site-verification" content="{{ $site->setting('site_google_verification') }}">@endif
    <meta name="geo.region" content="IN-TN"><meta name="geo.placename" content="{{ $site->text('location') }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="{{ $ogType }}"><meta property="og:locale" content="en_IN"><meta property="og:site_name" content="{{ $clinic }}">
    <meta property="og:title" content="{{ $title }}"><meta property="og:description" content="{{ $desc }}">
    <meta property="og:image" content="{{ $og }}"><meta property="og:url" content="{{ $canonical }}"><meta property="og:image:alt" content="{{ $clinic }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <script>/* the visitor's light/dark choice is applied before anything paints, so there is no flash */(function(){try{var d=document.documentElement,pref=localStorage.getItem('site-theme')||d.getAttribute('data-mode')||'system',dark=pref==='dark'||(pref==='system'&&matchMedia('(prefers-color-scheme: dark)').matches);d.setAttribute('data-theme',dark?'dark':'light');d.setAttribute('data-pref',pref)}catch(e){}})()</script>
    <link href="{{ $themeService->fontsUrl($theme) }}" rel="stylesheet" id="theme-font">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.css" rel="stylesheet">
    @include('partials.i18n-head')
    <link href="{{ asset('css/site.css') }}?v={{ filemtime(public_path('css/site.css')) }}" rel="stylesheet">
    <style id="theme-vars">{!! $themeService->css($theme) !!}</style>
    <script>document.documentElement.className = 'js';</script>
    @if ($site->setting('site_ga4_id'))<script async src="https://www.googletagmanager.com/gtag/js?id={{ $site->setting('site_ga4_id') }}"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','{{ $site->setting('site_ga4_id') }}',{anonymize_ip:true});</script>@endif
    @include('website.partials.schema')
    @stack('head')
</head>
<body>
    <a href="#main" class="skip">{{ __('Skip to content') }}</a>

    <aside class="topbar" aria-label="{{ __('Contact details') }}">
        <div class="wrap">
            <div class="group">
                @if ($firstHours)<span class="hide-md"><i class="bi bi-clock"></i>{{ $firstHours['days'] }}: {{ $firstHours['time'] }}</span>@endif
                @if ($first)<span class="hide-md"><i class="bi bi-geo-alt"></i>{{ $site->text('location') }}</span>@endif
                @php
                    $hPhone = $site->setting('hospital_phone');
                    $hDigits = $hPhone ? preg_replace('/\D+/', '', $hPhone) : null;
                @endphp
                @if ($phone || $hPhone)
                    <div class="topbar-phones">
                        @if ($hPhone && $hPhone !== $phone)
                            <a href="tel:+{{ $hDigits }}" class="phone-pill"><i class="bi bi-telephone-fill"></i>{{ $hPhone }}</a>
                        @endif
                        @if ($phone)
                            @if ($hPhone && $hPhone !== $phone)<span class="sep">·</span>@endif
                            <a href="tel:+{{ $phoneDigits }}" class="phone-pill"><i class="bi bi-telephone-fill"></i>{{ $phone }}</a>
                        @endif
                    </div>
                @endif
            </div>
            <div class="group">
                @if ($phone)<a href="tel:+{{ $phoneDigits }}" class="emergency"><i class="bi bi-exclamation-circle-fill"></i>{{ __('Emergency toothache? Call now') }}</a>@endif
                <a href="{{ route('portal.login') }}" class="portal-link"><i class="bi bi-person-circle"></i>{{ __('Patient Login') }}</a>
                @if ($site->setting('site_public_email'))<a href="mailto:{{ $site->setting('site_public_email') }}" class="hide-md"><i class="bi bi-envelope"></i>{{ $site->setting('site_public_email') }}</a>@endif
                @if ($socials)<span class="social">@foreach (['instagram' => 'bi-instagram', 'facebook' => 'bi-facebook', 'youtube' => 'bi-youtube'] as $k => $icon)@if (! empty($socials[$k]))<a href="{{ $socials[$k] }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($k) }}"><i class="bi {{ $icon }}"></i></a>@endif @endforeach</span>@endif
            </div>
        </div>
    </aside>

    <header class="header glass" data-zone="header" id="header">
        <div class="wrap">
            <a href="{{ route('home') }}" class="brand" aria-label="{{ $clinic }}: home">@include('website.partials.logo')</a>
            <nav class="nav" id="nav" aria-label="{{ __('Main') }}">
                @foreach ($nav as $item)
                    @if (! empty($item['mega']) && $item['mega']->isNotEmpty())
                        <div class="has-sub"><a href="{{ route($item['route']) }}" @if ($item['on']) aria-current="page" @endif aria-haspopup="true">{{ __($item['label']) }} <i class="bi bi-chevron-down chev"></i></a>
                            <div class="mega">
                                @php $groups = $item['mega']->groupBy(fn ($t) => $t->category ?: 'Treatments'); @endphp
                                <div class="mega-cols">
                                    <div class="mega-groups cols-{{ min($groups->count(), 3) }}">@foreach ($groups as $g => $list)<div class="mega-col">@if ($groups->count() > 1)<span class="sub-h">{{ $g }}</span>@endif @foreach ($list as $t)<a href="{{ route('site.treatment', $t->slug) }}"><span class="mi"><i class="bi {{ $t->icon }}"></i></span><span><b>{{ $t->title }}</b></span></a>@endforeach</div>@endforeach</div>
                                    <div class="mega-promo"><b>{{ __('Not sure what you need?') }}</b><p>{{ __('Come for a check-up. We explain your options and the cost before any treatment begins.') }}</p><a href="{{ route('site.book') }}" class="btn btn-gold btn-sm">{{ __('Book a consultation') }}</a></div>
                                </div>
                                <div class="mega-foot"><a href="{{ route('site.treatments') }}">{{ __('View all treatments') }} <i class="bi bi-arrow-right"></i></a></div>
                            </div></div>
                    @elseif (! empty($item['branches']))
                        <div class="has-sub"><a href="{{ route($item['route']) }}" @if ($item['on']) aria-current="page" @endif aria-haspopup="true">{{ __($item['label']) }} <i class="bi bi-chevron-down chev"></i></a>
                            <div class="sub"><span class="sub-h">{{ __('Our branches') }}</span>@foreach ($item['branches'] as $c)<a href="{{ $c['url'] }}"><i class="bi bi-geo-alt-fill"></i>{{ $c['name'] }}</a>@endforeach<a href="{{ route('site.contact') }}"><strong>{{ __('All locations & contact') }}</strong></a></div></div>
                    @else
                        <a href="{{ route($item['route']) }}" @if ($item['on']) aria-current="page" @endif>{{ __($item['label']) }}</a>
                    @endif
                @endforeach
            </nav>
            <div class="header-cta">
                @include('partials.locale-switcher-site')
                @if ($theme['show_toggle'])
                    <div class="theme-switch" data-theme-switch>
                        <button type="button" class="theme-btn glass glass-dark" data-zone="modals" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Colour theme: light, dark or system') }}" data-theme-btn><i class="bi bi-sun-fill ic-sun" aria-hidden="true"></i><i class="bi bi-moon-stars-fill ic-moon" aria-hidden="true"></i></button>
                        <div class="theme-menu glass" data-zone="modals" role="menu" aria-label="{{ __('Colour theme') }}" hidden>
                            <button type="button" role="menuitemradio" data-set-theme="system"><i class="bi bi-circle-half" aria-hidden="true"></i>{{ __('System') }}</button>
                            <button type="button" role="menuitemradio" data-set-theme="light"><i class="bi bi-sun" aria-hidden="true"></i>{{ __('Light') }}</button>
                            <button type="button" role="menuitemradio" data-set-theme="dark"><i class="bi bi-moon-stars" aria-hidden="true"></i>{{ __('Dark') }}</button>
                        </div>
                    </div>
                @endif
                @if ($phone)<a href="tel:+{{ $phoneDigits }}" class="hcall" aria-label="Call us on {{ $phone }}"><span class="hi"><i class="bi bi-telephone-fill"></i></span><span><small>{{ __('Call us') }}</small><b>{{ $phone }}</b></span></a>@endif
                <a href="{{ route('site.book') }}" class="btn btn-gold btn-sm"><i class="bi bi-calendar2-check"></i>{{ __('Book Appointment') }}</a>
                <button class="menu-btn" id="menuBtn" type="button" aria-label="{{ __('Open menu') }}" aria-expanded="false" aria-controls="nav"><i class="bi bi-list"></i></button>
            </div>
        </div>
    </header>

    @if (session('enquiry_sent'))
        <div class="flash" role="status"><div class="wrap"><i class="bi bi-check-circle-fill"></i><strong>{{ __('Enquiry received.') }}</strong><span>{{ session('enquiry_sent') }}</span></div></div>
    @endif

    <main id="main">@yield('content')</main>

    @include('website.partials.footer')

    <nav class="fab" aria-label="{{ __('Quick contact') }}">
        @if ($wa)<a class="wa glass glass-dark" data-zone="modals" href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hello, I would like to book a dental appointment.') }}" target="_blank" rel="noopener" aria-label="{{ __('Chat on WhatsApp') }}"><i class="bi bi-whatsapp"></i></a>@endif
        @if ($phone)<a class="tel glass glass-dark" data-zone="modals" href="tel:+{{ $phoneDigits }}" aria-label="{{ __('Call us') }}"><i class="bi bi-telephone-fill"></i></a>@endif
    </nav>
    <nav class="mbar glass" data-zone="mbar" aria-label="{{ __('Quick actions') }}">
        @if ($phone)<a href="tel:+{{ $phoneDigits }}"><i class="bi bi-telephone-fill"></i>{{ __('Call') }}</a>@else<a href="{{ route('site.contact') }}"><i class="bi bi-geo-alt-fill"></i>{{ __('Visit') }}</a>@endif
        @if ($wa)<a class="wa" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i>{{ __('WhatsApp') }}</a>@else<a href="{{ route('site.treatments') }}"><i class="bi bi-list-stars"></i>{{ __('Treatments') }}</a>@endif
        <a class="go" href="{{ route('site.book') }}"><i class="bi bi-calendar2-check-fill"></i>{{ __('Book now') }}</a>
    </nav>

    <div class="lightbox" data-zone="modals" id="lightbox" role="dialog" aria-modal="true" aria-label="{{ __('Photo viewer') }}">
        <button class="x" type="button" aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
        <button class="prev" type="button" aria-label="{{ __('Previous photo') }}"><i class="bi bi-chevron-left"></i></button>
        <button class="next" type="button" aria-label="{{ __('Next photo') }}"><i class="bi bi-chevron-right"></i></button>
        <figure><img src="" alt=""><figcaption></figcaption></figure>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.js"></script>
    <div class="toasts" id="toasts" aria-live="polite" aria-atomic="true"></div>
    <script src="{{ asset('js/site.js') }}?v={{ filemtime(public_path('js/site.js')) }}"></script>
    @stack('scripts')
</body>
</html>
