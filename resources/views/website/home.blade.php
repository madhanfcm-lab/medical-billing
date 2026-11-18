@extends('website.layout')
@section('title', $site->setting('site_seo_title') ?: $site->term('seo_noun').$site->inLocation().' | '.$clinic)
@php
    $n = count($cards);
    $branchWord = $n > 1 ? ucfirst(\App\Services\WebsiteContent::word($n)).' branches' : 'Our clinic';
    $rating = $site->rating() ? ['v' => $site->rating()['value'], 'n' => $site->rating()['count']] : null;
    $hours = $cards[0]['hours'][0] ?? null;
    $about = preg_split('/\R{2,}/', trim($site->text('about')));
    $reviewUrl = $site->googleUrl();
    $team = $site->doctors();
    $steps = $site->copy('steps');
    $years = $site->setting('site_established') ? max(0, now()->year - (int) $site->setting('site_established')) : 0;
    $heroImg = $site->heroImage();   // uploaded under Website → Content; no picture means no hero photo
    $aboutImg = $site->aboutImage() ?? ($photos->first() ? \App\Support\SiteImages::url($photos->first()->path) : null);
    // The gallery never repeats a picture used higher up the page, and leads with clinic or treatment photos rather than the team.
    $usedUrls = array_filter([$aboutImg, $heroImg]);
    $galleryPhotos = $photos->reject(fn ($p) => in_array(\App\Support\SiteImages::url($p->path), $usedUrls, true))->sortBy(fn ($p) => $p->category === 'team' ? 1 : 0)->values();
    $stats = array_values(array_filter([
        $site->patientsTreated() ? ['v' => $site->patientsTreated(), 'l' => 'Patients treated', 'plus' => true] : null,
        $years >= 1 ? ['v' => $years, 'l' => $years === 1 ? 'Year of care' : 'Years of care'] : null,
        $rating ? ['v' => (float) $rating['v'], 'dec' => 1, 'l' => 'Google rating ('.$rating['n'].' reviews)', 'star' => true] : null,
        $n ? ['v' => $n, 'l' => $n === 1 ? 'Branch' : 'Branches'.$site->inArea()] : null,
    ]));
@endphp
@push('head')@if ($heroImg)<link rel="preload" as="image" href="{{ $heroImg }}" fetchpriority="high">@endif @endpush
@section('content')
<section class="hero">
    <div class="wrap hero-wrap {{ $heroImg ? '' : 'no-photo' }}">
        <div class="hero-copy">
            <span class="hero-badge"><i class="bi bi-shield-check"></i> {{ $clinic }} · {{ $site->term('badge') }}</span>
            <h1>{{ ucfirst($site->term('clinic')).$site->inLocation() }}</h1>
            <p class="tagline">{{ $site->text('tagline') }}</p>
            <p class="lead">{{ $site->text('intro') }}</p>
            <div class="actions">
                <a href="{{ route('site.book') }}" class="btn btn-gold"><i class="bi bi-calendar2-check-fill"></i>{{ __('Book an Appointment') }}</a>
                @if ($phone)
                    <a href="tel:+{{ $phoneDigits }}" class="btn btn-ghost"><i class="bi bi-telephone-fill"></i>{{ __('Call :v1', ['v1' => $phone]) }}</a>
                @else
                    <a href="{{ route('site.treatments') }}" class="btn btn-ghost">{{ __('Explore Treatments') }}</a>
                @endif
            </div>
            <div class="hero-meta">
                @if ($n)<span><i class="bi bi-geo-alt-fill"></i>{{ $n > 1 ? $branchWord : $site->text('location') }}</span>@endif
                @if ($hours)<span><i class="bi bi-clock-fill"></i>{{ $hours['days'] }}: {{ $hours['time'] }}</span>@endif
                @if ($phone)<span><i class="bi bi-telephone-fill"></i>{{ $phone }}</span>@endif
            </div>
        </div>
        @if ($heroImg)
        <div class="hero-media">
            <div class="hero-card">
                <img class="hero-bg" src="{{ $heroImg }}" alt="{{ $clinic }}" width="900" height="900" fetchpriority="high" decoding="async">
                @if ($rating)<div class="hero-flag top glass glass-dark glass-img" data-zone="badges"><i class="bi bi-star-fill"></i><span><b>{{ __(':v1 Google rating', ['v1' => number_format((float) $rating['v'], 1)]) }}</b>{{ __(':v1 reviews', ['v1' => $rating['n']]) }}</span></div>@endif
                @if ($years >= 1)<div class="hero-flag mid glass glass-dark glass-img" data-zone="badges"><i class="bi bi-award-fill"></i><span><b>{{ $years }} {{ \Illuminate\Support\Str::plural('year', $years) }}</b>{{ __('of care') }}</span></div>@endif
                <div class="hero-flag bottom glass glass-dark glass-img" data-zone="badges"><i class="bi bi-buildings-fill"></i><span><b>{{ $n > 1 ? $n.' branches' : 'Our clinic' }}</b>{{ trim($site->inArea()) }}</span></div>
            </div>
        </div>
        @endif
    </div>
</section>

<section class="facts" aria-label="{{ __('At a glance') }}"><div class="wrap">
    <div class="facts-card">
        <a class="fact" href="#locations"><span class="ic"><i class="bi bi-buildings"></i></span><div><b>{{ $branchWord }}</b><span>{{ $n ? collect($cards)->pluck('name')->take(3)->implode(' · ') : $site->text('location') }}</span></div></a>
        @if ($hours)<div class="fact"><span class="ic"><i class="bi bi-clock"></i></span><div><b>{{ $hours['time'] }}</b><span>{{ $hours['days'] }}</span></div></div>@else<a class="fact" href="#locations"><span class="ic"><i class="bi bi-geo-alt"></i></span><div><b>{{ __('Find us') }}</b><span>{{ __('Addresses and directions') }}</span></div></a>@endif
        @if ($phone)<a class="fact" href="tel:+{{ $phoneDigits }}"><span class="ic"><i class="bi bi-telephone"></i></span><div><b>{{ $phone }}</b><span>{{ $wa ? __('Call or WhatsApp us') : __('Call us') }}</span></div></a>@else<a class="fact" href="#enquiry"><span class="ic"><i class="bi bi-chat-left-heart"></i></span><div><b>{{ __('Request a call back') }}</b><span>{{ __('We ring you to arrange a time') }}</span></div></a>@endif
        @if ($rating)<a class="fact" href="{{ $reviewUrl }}" target="_blank" rel="noopener"><span class="ic"><i class="bi bi-star"></i></span><div><b>{{ number_format((float) $rating['v'], 1) }} <span class="stars" style="display:inline">★</span> {{ __('on Google') }}</b><span>{{ __(':v1 patient reviews', ['v1' => $rating['n']]) }}</span></div></a>
        @else<a class="fact" href="#enquiry"><span class="ic"><i class="bi bi-calendar2-check"></i></span><div><b>{{ __('Book online') }}</b><span>{{ __('Request an appointment') }}</span></div></a>@endif
    </div>
</div></section>

<section class="section" id="about">
    <div class="wrap about {{ $aboutImg ? '' : 'no-photo' }}">
        @if ($aboutImg)
        <div class="about-media">
            <div class="photo"><img src="{{ $aboutImg }}" alt="{{ $clinic }}" width="900" height="970" loading="lazy" decoding="async"></div>
            @if ($site->setting('site_established'))<div class="about-badge"><b>{{ $site->setting('site_established') }}</b><span>{{ __('Established') }}</span></div>@endif
        </div>
        @endif
        <div>
            <span class="eyebrow">{{ __('About us') }}</span>
            <div class="head" style="margin:16px 0 22px"><h2>{{ __('Care you can trust,') }} <span class="serif">{{ __('close to home') }}</span></h2></div>
            <div class="prose"><p>{{ $about[0] }}</p>@if (isset($about[1]))<p>{{ $about[1] }}</p>@endif</div>
            @if (count($stats) > 1)<dl class="stats">@foreach ($stats as $s)<div><dt><span data-count="{{ $s['v'] }}" @if (! empty($s['dec'])) data-decimals="{{ $s['dec'] }}" @endif>{{ ! empty($s['dec']) ? number_format($s['v'], $s['dec']) : number_format($s['v']) }}</span>@if (! empty($s['plus']))+@endif @if (! empty($s['star']))<span class="star">★</span>@endif</dt><dd>{{ $s['l'] }}</dd></div>@endforeach</dl>@endif
            <ul class="ticks">@foreach (collect($site->copy('why'))->take(3) as $w)<li><i class="bi bi-check2"></i>{{ $w['title'] }}</li>@endforeach</ul>
            <div class="actions"><a href="{{ route('site.about') }}" class="btn btn-brand">{{ __('Our story') }} <i class="bi bi-arrow-right"></i></a><a href="#enquiry" class="btn btn-line">{{ __('Book an Appointment') }}</a></div>
        </div>
    </div>
</section>

<section class="section sage" id="treatments">
    <div class="wrap">
        <div class="head-row"><div class="head"><span class="eyebrow">{{ __('Treatments') }}</span><h2>{{ __('Complete :v1,', ['v1' => $site->term('care')]) }} <span class="serif">{{ __('under one roof') }}</span></h2></div><a href="{{ route('site.treatments') }}" class="btn btn-line">{{ __('All treatments') }} <i class="bi bi-arrow-right"></i></a></div>
        <div class="cards">@foreach ($treatments as $i => $t)@include('website.partials.treatment-card', ['t' => $t, 'i' => $i])@endforeach</div>
        <div class="pills"><span class="lbl">{{ __('Also available:') }}</span>@foreach ($site->copy('more_treatments') as $m)<span class="pill"><i class="bi bi-check2-circle"></i>{{ $m }}</span>@endforeach</div>
    </div>
</section>

@if ($site->cases()->isNotEmpty())
<section class="section" id="smiles">
    <div class="wrap">
        <div class="head center"><span class="eyebrow">{{ __('Real results') }}</span><h2>{{ $site->termSplit('results_title')[0] }} <span class="serif">{{ $site->termSplit('results_title')[1] }}</span></h2><p>{!! __('Drag the handle to compare before and after. Shown with each patient\'s written consent. Results differ from person to person.') !!}</p></div>
        <div class="cases cases-{{ min($site->cases()->count(), 3) }}">@foreach ($site->cases()->take(3) as $c)
            <figure class="ba" data-ba style="--pos: 50%">
                <img class="ba-after" src="{{ \App\Support\SiteImages::url($c->after_path) }}" alt="After: {{ $c->title }}" width="800" height="600" loading="lazy" decoding="async">
                <img class="ba-before" src="{{ \App\Support\SiteImages::url($c->before_path) }}" alt="Before: {{ $c->title }}" width="800" height="600" loading="lazy" decoding="async">
                <span class="ba-tag b">{{ __('Before') }}</span><span class="ba-tag a">{{ __('After') }}</span>
                <span class="ba-line" aria-hidden="true"><i class="bi bi-arrows-expand-vertical"></i></span>
                <input class="ba-range" type="range" min="0" max="100" value="50" aria-label="Compare before and after: {{ $c->title }}">
                <figcaption><b>{{ $c->title }}</b>@if ($c->treatment)<span>{{ $c->treatment }}</span>@endif @if ($c->note)<small>{{ $c->note }}</small>@endif</figcaption>
            </figure>@endforeach</div>
    </div>
</section>
@endif

<section class="section ivory" id="why">
    <div class="wrap">
        <div class="head center"><span class="eyebrow">{{ __('Why :v1', ['v1' => \Illuminate\Support\Str::before($clinic, ' ')]) }}</span><h2>{{ __('Care that feels') }} <span class="serif">{{ __('unhurried') }}</span></h2><p>{{ __('We want you to leave understanding :v1, comfortable with the plan, and clear about the cost.', ['v1' => $site->term('body')]) }}</p></div>
        <div class="why">@foreach ($site->copy('why') as $i => $y)<div class="why-item"><div class="ic"><i class="bi {{ $y['icon'] }}"></i></div><h3>{{ $y['title'] }}</h3><p>{{ $y['text'] }}</p></div>@endforeach</div>
    </div>
</section>

@if ($team->isNotEmpty())
<section class="section" id="team">
    <div class="wrap">
        <div class="head-row"><div class="head"><span class="eyebrow">{{ __('Our doctors') }}</span><h2>{{ __('The :v1 who will', ['v1' => $site->term('practitioners')]) }} <span class="serif">{{ __('look after you') }}</span></h2></div><a href="{{ route('site.doctors') }}" class="btn btn-line">{{ __('Meet the team') }} <i class="bi bi-arrow-right"></i></a></div>
        <div class="team {{ $team->count() < 3 ? 'few' : '' }}">@foreach ($team as $i => $d)@include('website.partials.doctor-card', ['d' => $d, 'i' => $i])@endforeach</div>
    </div>
</section>
@endif

<section class="section ivory" id="steps">
    <div class="wrap">
        <div class="head center"><span class="eyebrow">{{ __('Your visit') }}</span><h2>{{ __('Simple from the') }} <span class="serif">{{ __('first call') }}</span></h2><p>{{ __('No confusion, no surprises. Here is what to expect.') }}</p></div>
        <div class="steps">@foreach ($steps as $s)<div class="step"><h3>{{ $s['title'] }}</h3><p>{{ $s['text'] }}</p></div>@endforeach</div>
    </div>
</section>

@if ($galleryPhotos->isNotEmpty())
<section class="section" id="gallery">
    <div class="wrap">
        <div class="head-row"><div class="head"><span class="eyebrow">{{ __('Gallery') }}</span><h2>{{ __('A look') }} <span class="serif">{{ __('inside') }}</span></h2></div><a href="{{ route('site.gallery') }}" class="btn btn-line">{{ __('View all photos') }} <i class="bi bi-arrow-right"></i></a></div>
        <div class="strip {{ $galleryPhotos->count() < 3 ? 'few' : '' }}">@foreach ($galleryPhotos->take(5) as $p)<a href="{{ \App\Support\SiteImages::url($p->path) }}" data-lightbox data-caption="{{ $p->caption }}"><img src="{{ \App\Support\SiteImages::url($p->path) }}" alt="{{ $p->caption ?: $clinic }}" loading="lazy" decoding="async"></a>@endforeach</div>
    </div>
</section>
@endif

@if ($n)
<section class="section {{ $galleryPhotos->isNotEmpty() ? 'ivory' : '' }}" id="locations">
    <div class="wrap">
        <div class="head center"><span class="eyebrow">{{ __('Find us') }}</span><h2>{{ $n > 1 ? ucfirst(\App\Services\WebsiteContent::word($n)).' branches, ' : '' }}<span class="serif">{{ __('close to home') }}</span></h2><p>{{ __('Walk in, or book ahead. Call us for directions or if you are running late.') }}</p></div>
        @include('website.partials.branch-tabs')
    </div>
</section>
@endif

<section class="section {{ $galleryPhotos->isNotEmpty() ? '' : 'ivory' }}" id="reviews">
    <div class="wrap">
        @if ($rating || $site->reviews())
        <div class="greviews">
            <div class="gscore">
                <span class="glogo" role="img" aria-label="{{ __('Google') }}"><svg viewBox="0 0 48 48" width="28" height="28" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4.1 7.1-10.1 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.7a14.5 14.5 0 0 1 0-9.4l-7.9-6.1a24 24 0 0 0 0 21.6l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.9 2.3-8.4 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg><b>{{ __('Google') }}</b></span>
                @if ($rating)<div class="gbig"><span>{{ number_format((float) $rating['v'], 1) }}</span><span class="stars" aria-hidden="true">★</span></div>
                <p class="gcount">{{ __(':v1 reviews', ['v1' => $rating['n']]) }}</p>@else<p class="gcount">{{ __('What patients say about us') }}</p>@endif
                <a href="{{ $reviewUrl }}" target="_blank" rel="noopener" class="btn btn-brand">{{ __('Read all reviews on Google') }}</a>
            </div>
            @if ($site->reviews())
                @php $revs = collect($site->reviews()); @endphp
                <div class="gcarousel" role="region" aria-label="{{ __('Patient reviews from Google') }}" tabindex="0">
                    <div class="gtrack @if ($revs->count() >= 3) run @endif">
                        @foreach ($revs->count() >= 3 ? $revs->concat($revs) : $revs as $k => $r)
                            <figure class="grev" @if ($revs->count() >= 3 && $k >= $revs->count()) aria-hidden="true" @endif>
                                <div class="grev-top"><span class="av" aria-hidden="true">{{ strtoupper(mb_substr($r['author'], 0, 1)) }}</span><div><b>{{ $r['author'] }}</b>@if ($r['when'])<small>{{ $r['when'] }}</small>@endif</div></div>
                                <span class="stars" aria-label="{{ $r['rating'] }} out of 5">{{ str_repeat('★', $r['rating']) }}</span>
                                <p>{{ \Illuminate\Support\Str::limit($r['text'], 190) }}</p>
                            </figure>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
        <p class="attrib">{{ __('Rating and reviews are read from Google and shown as written.') }}</p>
        @else
        <div class="gcard">
            <div class="g"><i class="bi bi-google"></i></div>
            <div><h3>{{ __('See what patients say about us on Google') }}</h3><p>{{ __('Read recent reviews, see photos and get directions on Google Maps.') }}</p></div>
            <a href="{{ $reviewUrl }}" target="_blank" rel="noopener" class="btn btn-brand"><i class="bi bi-star-fill"></i>{{ __('View on Google') }}</a>
        </div>
        @endif
    </div>
</section>

@if ($site->articles()->isNotEmpty())
<section class="section sage"><div class="wrap">
    <div class="head-row"><div class="head"><span class="eyebrow">{{ __(':v1 insights', ['v1' => $site->term('blog')]) }}</span><h2>{{ __('From our') }} <span class="serif">{{ __('blog') }}</span></h2></div><a href="{{ route('site.blog') }}" class="btn btn-line">{{ __('All articles') }} <i class="bi bi-arrow-right"></i></a></div>
    <div class="posts">@foreach ($site->articles(3) as $a)@include('website.partials.post-card', ['a' => $a])@endforeach</div>
</div></section>
@endif

@include('website.partials.enquiry-section')
@include('website.partials.pay-strip')
@include('website.partials.faq')
@include('website.partials.band')
@endsection
