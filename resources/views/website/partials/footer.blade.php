@php
    $socials = array_filter(['instagram' => $site->setting('site_instagram'), 'facebook' => $site->setting('site_facebook'), 'youtube' => $site->setting('site_youtube')]);
    $about1 = \Illuminate\Support\Str::of($site->text('about'))->before("\n")->before('. ')->rtrim('.')->append('.')->toString();
@endphp
<footer class="footer">
    <div class="wrap">
        <div class="footer-grid">
            <div class="footer-brand">
                <div>
                @include('website.partials.logo', ['light' => true])
                <p>{{ $about1 }}</p>
                @if ($site->rating())<a class="g-badge" href="{{ $site->googleUrl() }}" target="_blank" rel="noopener"><i class="bi bi-google"></i><span><b>{{ number_format($site->rating()['value'], 1) }} <span class="stars">★★★★★</span></b>{{ __(':v1 Google reviews', ['v1' => $site->rating()['count']]) }}</span></a>@endif
                </div>
                <div class="social">
                    @if ($phone)<a href="tel:+{{ $phoneDigits }}" aria-label="{{ __('Call us') }}"><i class="bi bi-telephone"></i></a>@endif
                    @if ($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" aria-label="{{ __('WhatsApp') }}"><i class="bi bi-whatsapp"></i></a>@endif
                    @foreach (['instagram' => 'bi-instagram', 'facebook' => 'bi-facebook', 'youtube' => 'bi-youtube'] as $k => $icon)@if (! empty($socials[$k]))<a href="{{ $socials[$k] }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($k) }}"><i class="bi {{ $icon }}"></i></a>@endif @endforeach
                </div>
            </div>
            <div>
                <h3 class="footer-title">{{ __('Explore') }}</h3>
                <ul>
                    <li><a href="{{ route('home') }}">{{ __('Home') }}</a></li><li><a href="{{ route('site.about') }}">{{ __('About us') }}</a></li><li><a href="{{ route('site.treatments') }}">{{ __('Treatments') }}</a></li>
                    @if ($site->articles()->isNotEmpty())<li><a href="{{ route('site.blog') }}">{{ __('Blog') }}</a></li>@endif
                    @if ($site->doctors()->isNotEmpty())<li><a href="{{ route('site.doctors') }}">{{ __('Our team') }}</a></li>@endif
                    @if ($site->photos()->isNotEmpty())<li><a href="{{ route('site.gallery') }}">{{ __('Gallery') }}</a></li>@endif<li><a href="{{ route('site.technology') }}">{{ __('Technology & facilities') }}</a></li><li><a href="{{ route('site.resources') }}">{{ __('Patient resources') }}</a></li><li><a href="{{ route('portal.login') }}">{{ __('Patient login') }}</a></li><li><a href="{{ route('site.contact') }}">{{ __('Contact & locations') }}</a></li>
                </ul>
            </div>
            <div>
                <h3 class="footer-title">{{ __('Treatments') }}</h3>
                <ul>@foreach ($site->treatments()->take(6) as $t)<li><a href="{{ route('site.treatment', $t->slug) }}">{{ $t->title }}</a></li>@endforeach</ul>
            </div>
            @foreach ($cards as $c)
                <div>
                    <h3 class="footer-title"><a href="{{ $c['url'] }}">{{ $c['name'] }}</a></h3>
                    @if ($c['address'])<p>{{ $c['address'] }}</p>@endif
                    @foreach ($c['hours'] as $h)<p style="margin-top:6px;font-size:.88rem">{{ $h['days'] }}: {{ $h['time'] }}</p>@endforeach
                    @if ($c['phone'])<p style="margin-top:10px"><a href="tel:+{{ $c['digits'] }}">{{ $c['phone'] }}</a></p>@endif
                </div>
            @endforeach
        </div>
        <div class="footer-bottom">
            <div>&copy; {{ date('Y') }} {{ $clinic }}. {{ __('All rights reserved.') }}</div>
            <div><a href="{{ route('site.privacy') }}">{{ __('Privacy') }}</a> · <a href="{{ url('/sitemap.xml') }}">{{ __('Sitemap') }}</a> · <a href="{{ $site->googleUrl() }}" target="_blank" rel="noopener">{{ __('Find us on Google') }}</a></div>
        </div>
    </div>
</footer>
