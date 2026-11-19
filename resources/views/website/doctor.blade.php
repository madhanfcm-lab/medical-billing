@extends('website.layout')
@section('title', $d->name.($d->specialization ? ', '.$d->specialization : '').' | '.$clinic)
@section('description', \Illuminate\Support\Str::limit(trim($d->name.($d->qualifications ? ' ('.$d->qualifications.')' : '').($d->specialization ? ', '.$d->specialization : '').' at '.$clinic.', '.$site->text('location').'. '.($d->bio ?? '')), 158))
@if ($d->photo_path)@section('og_image', \App\Support\SiteImages::url($d->photo_path))@endif
@push('head')
<script type="application/ld+json">{!! json_encode(array_filter(['@@context' => 'https://schema.org', '@type' => 'Person', 'name' => $d->name, 'jobTitle' => $d->specialization, 'description' => $d->bio, 'image' => $d->photo_path ? \App\Support\SiteImages::url($d->photo_path) : null, 'url' => url()->current(), 'worksFor' => ['@type' => $site->schemaType(), 'name' => $clinic, 'url' => url('/')]]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@section('content')
@include('website.partials.page-hero', ['current' => $d->name, 'trail' => ['Our Doctors' => route('site.doctors')], 'heading' => e($d->name), 'lead' => $d->specialization])
<section class="section"><div class="wrap profile">
    <div class="portrait" style="view-transition-name: dr-{{ \Illuminate\Support\Str::slug($d->name) }}"><img src="{{ ($d->photo_path && \App\Support\SiteImages::url($d->photo_path)) ? \App\Support\SiteImages::url($d->photo_path) : asset('images/site/doctor-placeholder.svg') }}" alt="{{ $d->name }}" width="720" height="830" decoding="async"></div>
    <div>
        <h2 style="font-size:clamp(1.7rem,3vw,2.3rem)">{{ $d->name }}</h2>
        @if ($d->specialization)<div class="role">{{ $d->specialization }}</div>@endif
        @if ($d->qualifications)<p style="margin-top:6px;color:var(--muted)"><strong style="color:var(--ink)">{{ __('Qualifications:') }}</strong> {{ $d->qualifications }}</p>@endif
        @if ($d->experience_years)<p style="color:var(--muted)"><strong style="color:var(--ink)">{{ __('Experience:') }}</strong> {{ $d->experience_years }} {{ \Illuminate\Support\Str::plural('year', $d->experience_years) }}</p>@endif
        @if ($d->bio)<div class="prose" style="margin-top:20px">@foreach (preg_split('/\R{2,}/', trim($d->bio)) as $p)<p>{{ $p }}</p>@endforeach</div>@endif
        <div class="actions"><a class="btn btn-gold" href="{{ route('site.contact') }}#enquiry"><i class="bi bi-calendar2-check-fill"></i>{{ __('Request an appointment') }}</a>@if ($phone)<a class="btn btn-line" href="tel:+{{ $phoneDigits }}"><i class="bi bi-telephone-fill"></i>{{ $phone }}</a>@endif</div>
    </div>
</div></section>
@if ($others->isNotEmpty())<section class="section ivory"><div class="wrap"><div class="head"><h2>{{ __('Our other :v1', ['v1' => $site->term('practitioners')]) }}</h2></div><div class="team few">@foreach ($others as $i => $o)@include('website.partials.doctor-card', ['d' => $o, 'i' => $i])@endforeach</div></div></section>@endif
@include('website.partials.enquiry-section')
@endsection
