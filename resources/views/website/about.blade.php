@extends('website.layout')
@section('title', 'About us | '.$clinic)
@section('description', 'About '.$clinic.': who we are and how we look after our patients'.$site->inLocation().'.')
@php $about = preg_split('/\R{2,}/', trim($site->text('about'))); @endphp
@section('content')
@include('website.partials.page-hero', ['current' => 'About us', 'heading' => 'About <span class="serif">'.e($clinic).'</span>', 'lead' => $site->text('intro')])

<section class="section">
    @php $aboutPic = $site->aboutImage() ?? ($site->photos('clinic')->first() ? \App\Support\SiteImages::url($site->photos('clinic')->first()->path) : null); @endphp
    <div class="wrap about {{ $aboutPic ? '' : 'no-photo' }}">
        @if ($aboutPic)<div class="about-media reveal"><div class="photo"><img src="{{ $aboutPic }}" alt="{{ $clinic }}" width="900" height="1000" decoding="async"></div>@if ($site->setting('site_established'))<div class="about-badge"><b>{{ $site->setting('site_established') }}</b><span>{{ __('Established') }}</span></div>@endif</div>@endif
        <div class="reveal" style="--d:.1s">
            <span class="eyebrow">{{ __('Our story') }}</span>
            <div class="head" style="margin:16px 0 22px"><h2>{{ $site->term('about_title') }} <span class="serif">{{ $site->term('about_word') }}</span></h2></div>
            <div class="prose">@foreach ($about as $p)<p>{{ $p }}</p>@endforeach</div>
            <div class="actions"><a href="{{ route('site.contact') }}#enquiry" class="btn btn-gold">{{ __('Book Appointment') }}</a><a href="{{ route('site.treatments') }}" class="btn btn-line">{{ __('Our treatments') }}</a></div>
        </div>
    </div>
</section>

<section class="section ivory">
    <div class="wrap">
        <div class="head center reveal"><span class="eyebrow">{{ __('How we work') }}</span><h2>{{ __('What you can') }} <span class="serif">{{ __('expect from us') }}</span></h2></div>
        <div class="why">@foreach ($site->copy('why') as $i => $y)<div class="why-item reveal" style="--d: {{ $i * .07 }}s"><div class="ic"><i class="bi {{ $y['icon'] }}"></i></div><h3>{{ $y['title'] }}</h3><p>{{ $y['text'] }}</p></div>@endforeach</div>
    </div>
</section>

@if ($site->doctors()->isNotEmpty())
<section class="section">
    <div class="wrap">
        <div class="head-row"><div class="head reveal"><span class="eyebrow">{{ __('Our :v1', ['v1' => $site->term('practitioners')]) }}</span><h2>{{ __('Meet') }} <span class="serif">{{ __('the team') }}</span></h2></div><a href="{{ route('site.doctors') }}" class="btn btn-line reveal">{{ __('Full profiles') }} <i class="bi bi-arrow-right"></i></a></div>
        <div class="team {{ $site->doctors()->count() < 3 ? 'few' : '' }}">@foreach ($site->doctors() as $i => $d)@include('website.partials.doctor-card', ['d' => $d, 'i' => $i])@endforeach</div>
    </div>
</section>
@endif

@include('website.partials.band')
@endsection
