@extends('website.layout')
@section('title', $treatment->seo_title ?: $treatment->title.$site->inArea().' | '.$clinic)
@section('description', $treatment->seo_description ?: \Illuminate\Support\Str::limit($treatment->summary, 155))
@if ($treatment->image)@section('og_image', $treatment->image)@endif
@php $paras = preg_split('/\R{2,}/', trim((string) $treatment->body)); @endphp
@push('head')
<script type="application/ld+json">{!! json_encode(['@@context' => 'https://schema.org', '@type' => 'MedicalProcedure', 'name' => $treatment->title, 'description' => $treatment->summary, 'url' => url()->current()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@if ($faqs)<script type="application/ld+json">{!! json_encode(['@@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => collect($faqs)->map(fn ($f) => ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]])->all()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>@endif
@endpush
@section('content')
@include('website.partials.page-hero', ['current' => $treatment->title, 'trail' => ['Treatments' => route('site.treatments')], 'heading' => e($treatment->title), 'lead' => $treatment->summary])
<section class="section">
    <div class="wrap t-layout">
        <div>
            @if ($treatment->image)<div class="t-hero-img reveal" style="view-transition-name: tr-{{ $treatment->slug }}"><img src="{{ $treatment->image }}" alt="{{ $treatment->title }}" width="1200" height="675" decoding="async"></div>@endif
            <nav class="t-nav" aria-label="{{ __('On this page') }}"><a href="#overview">{{ __('Overview') }}</a>@if ($treatment->benefits)<a href="#benefits">{{ __('Benefits') }}</a>@endif<a href="#cost">{{ __('Cost') }}</a>@if ($faqs)<a href="#faq">{{ __('Questions') }}</a>@endif</nav>
            <div class="prose reveal" id="overview">@foreach ($paras as $p)@if ($p !== '')<p>{{ $p }}</p>@endif @endforeach</div>
            <p class="notice" style="margin-top:28px">{{ __('This page is general information to help you prepare for a consultation. Whether :v1 suits you, the options and the risks can only be decided by a :v2 after examining you.', ['v1' => strtolower($treatment->title), 'v2' => $site->term('practitioner')]) }}</p>
            @if ($treatment->benefits)
                <div class="head" id="benefits" style="margin:44px 0 0"><h2 style="font-size:1.7rem">{{ __('Why it') }} <span class="serif">{{ __('helps') }}</span></h2></div>
                <ul class="ticks reveal">@foreach ($treatment->benefits as $b)<li><i class="bi bi-check2"></i>{{ $b }}</li>@endforeach</ul>
            @endif
            <div class="t-cost" id="cost"><h2>{{ __('Cost') }}</h2><p>{{ $site->term('cost_lead') }} {{ __('We give you an estimate after examining you, and explain it before any treatment begins.') }}@if (($treatment->tag ?? null) === 'Instalments available') {{ __('Instalments are available for this treatment.') }}@endif</p></div>
            @if ($faqs)
                <div class="head" id="faq" style="margin:52px 0 20px"><h2 style="font-size:1.7rem">{{ __('Common') }} <span class="serif">{{ __('questions') }}</span></h2></div>
                <div class="faq" style="margin:0;max-width:none">@foreach ($faqs as $i => $f)<details class="reveal" @if ($i === 0) open @endif><summary>{{ $f['q'] }}<i class="bi bi-plus-lg"></i></summary><div class="ans">{{ $f['a'] }}</div></details>@endforeach</div>
            @endif
        </div>
        <aside class="t-side">
            <div class="form-card" id="enquiry"><h3>{{ __('Enquire about :v1', ['v1' => $treatment->title]) }}</h3><p class="sub">{{ __('We will call you to arrange a visit.') }}</p>@include('website.partials.enquiry-form', ['uid' => 'side', 'treatment' => $treatment->title, 'compact' => true])</div>
            @if ($phone)<div class="callbox"><small>{{ __('Prefer to talk? Call us') }}</small><a href="tel:+{{ $phoneDigits }}">{{ $phone }}</a></div>@endif
        </aside>
    </div>
</section>
@if ($related->isNotEmpty())
<section class="section ivory"><div class="wrap">
    <div class="head center reveal"><span class="eyebrow">{{ __('More care') }}</span><h2>{{ __('Other') }} <span class="serif">{{ __('treatments') }}</span></h2></div>
    <div class="rel">@foreach ($related as $i => $t)@include('website.partials.treatment-card', ['t' => $t, 'i' => $i])@endforeach</div>
</div></section>
@endif
@include('website.partials.band')
@endsection
