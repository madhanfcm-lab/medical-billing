@extends('website.layout')
@section('title', $article->seo_title ?: $article->title.' | '.$clinic)
@section('description', $article->seo_description ?: \Illuminate\Support\Str::limit($article->excerpt, 158))
@section('og_type', 'article')
@if ($article->image_path)@section('og_image', \App\Support\SiteImages::url($article->image_path))@endif
@push('head')
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $article->title, 'description' => $article->excerpt, 'datePublished' => $article->published_at->toIso8601String(), 'dateModified' => $article->updated_at->toIso8601String(), 'image' => $article->image_path ? \App\Support\SiteImages::url($article->image_path) : null, 'author' => ['@type' => 'Person', 'name' => $article->author ?: $clinic], 'publisher' => ['@type' => 'Organization', 'name' => $clinic, 'logo' => ['@type' => 'ImageObject', 'url' => asset('images/brand/logo-wide.png')]], 'mainEntityOfPage' => url()->current()]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@section('content')
@include('website.partials.page-hero', ['current' => $article->title, 'trail' => ['Blog' => route('site.blog')], 'heading' => e($article->title), 'lead' => $article->excerpt])

<section class="section">
    <div class="wrap">
        <div class="article">
            <div class="article-pills">
                <span class="article-pill"><i class="bi bi-journal-medical"></i> {{ __('Dental Health') }}</span>
                <span class="article-pill"><i class="bi bi-calendar3"></i> {{ $article->published_at->translatedFormat('d M Y') }}</span>
                <span class="article-pill"><i class="bi bi-clock"></i> {{ __(':v1 min read', ['v1' => $article->reading_minutes]) }}</span>
                @if ($article->author)
                    <span class="article-pill"><i class="bi bi-person-check"></i> {{ $article->author }}</span>
                @endif
                <span class="article-pill"><i class="bi bi-shield-check"></i> {{ __('Medically Reviewed') }}</span>
            </div>

            @if ($article->image_path)
                <div class="t-hero-img" style="margin-bottom:36px; border-radius:var(--r-xl); overflow:hidden; border:1px solid var(--line); box-shadow:var(--shadow-md); max-height:500px;">
                    <img src="{{ \App\Support\SiteImages::url($article->image_path) }}" alt="{{ $article->title }}" width="1200" height="675" decoding="async" style="width:100%;height:100%;object-fit:cover;display:block">
                </div>
            @endif

            @php $heads = \App\Support\ArticleFormatter::headings($article->body); @endphp
            @if (count($heads) >= 3)<nav class="toc" aria-label="{{ __('In this article') }}"><b>{{ __('In this article') }}</b><ol>@foreach ($heads as $id => $h)<li><a href="#{{ $id }}">{{ $h }}</a></li>@endforeach</ol></nav>@endif
            <div class="prose">
                {!! \App\Support\ArticleFormatter::html($article->body) !!}
            </div>
            <div class="share"><span>{{ __('Share:') }}</span>
                <a href="https://wa.me/?text={{ rawurlencode($article->title.' '.url()->current()) }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i>{{ __('WhatsApp') }}</a>
                <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode(url()->current()) }}" target="_blank" rel="noopener"><i class="bi bi-facebook"></i>{{ __('Facebook') }}</a>
                <a href="mailto:?subject={{ rawurlencode($article->title) }}&body={{ rawurlencode(url()->current()) }}"><i class="bi bi-envelope"></i>{{ __('E-mail') }}</a>
            </div>

            <div class="notice" style="margin-top:40px">
                <div style="display:flex;gap:14px;align-items:flex-start">
                    <i class="bi bi-info-circle-fill" style="font-size:1.35rem;color:var(--gold-dark);flex-shrink:0;margin-top:2px"></i>
                    <div>
                        <strong style="color:var(--ink);display:block;margin-bottom:4px;font-size:1.02rem">{{ __('Clinical Educational Guidance') }}</strong>
                        {{ __('This article is written for general patient education. It is not a substitute for an in-person examination, radiographic assessment, or clinical diagnosis. If you are experiencing pain, sensitivity, or dental trauma, please') }} <a href="{{ route('site.contact') }}#enquiry">{{ __('book a visit') }}</a> {{ __('with our dental specialists.') }}
                    </div>
                </div>
            </div>

            <div class="article-author-card" style="margin-top:36px">
                @php $authorDoc = $article->author ? $site->doctors()->first(fn ($d) => str_contains(strtolower($article->author), strtolower(trim(preg_replace('/^dr\.?\s*/i', '', $d->name))))) : null; $authorPic = $authorDoc && $authorDoc->photo_path ? \App\Support\SiteImages::url($authorDoc->photo_path) : null; @endphp
                <div class="article-author-avatar">
                    @if ($authorPic)<img src="{{ $authorPic }}" alt="{{ $authorDoc->name }}" style="width:100%;height:100%;object-fit:cover;border-radius:50%">@else<i class="bi bi-hospital"></i>@endif
                </div>
                <div class="article-author-info">
                    <b>{{ $article->author ?: $clinic.' Clinical Team' }}</b>
                    <span>{{ __('Consultation & Specialized Care · Kundrathur, Chennai') }}</span>
                </div>
            </div>

            <div style="background:linear-gradient(135deg, var(--teal-900), var(--teal-950)); color:#fff; border-radius:var(--r-lg); padding:32px; margin-top:36px; display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:20px; box-shadow:var(--shadow-md); border:1px solid rgba(255,255,255,0.08)">
                <div style="max-width:440px">
                    <h3 style="color:#fff; font-size:1.35rem; margin-bottom:6px">{{ __('Have questions about your teeth or gums?') }}</h3>
                    <p style="color:var(--teal-100); font-size:.92rem; margin:0; line-height:1.5">{{ __('Schedule a comprehensive check-up with Dr. Surya and Dr. Harini at our Kundrathur clinic.') }}</p>
                </div>
                <div style="display:flex; gap:12px; flex-wrap:wrap">
                    <a href="#enquiry" class="btn btn-gold"><i class="bi bi-calendar2-check-fill"></i> {{ __('Request Appointment') }}</a>
                    @if($phone)<a href="tel:+{{ $phoneDigits }}" class="btn btn-teal-outline" style="color:#fff;border-color:rgba(255,255,255,0.3)"><i class="bi bi-telephone-fill"></i> {{ __('Call Clinic') }}</a>@endif
                </div>
            </div>
        </div>
    </div>
</section>

@if ($more->isNotEmpty())
<section class="section ivory">
    <div class="wrap">
        <div class="head">
            <span class="eyebrow">{{ __('Continue reading') }}</span>
            <h2>{{ __('More to read') }}</h2>
        </div>
        <div class="posts">
            @foreach ($more as $a)
                @include('website.partials.post-card', ['a' => $a])
            @endforeach
        </div>
    </div>
</section>
@endif

@include('website.partials.enquiry-section')
@endsection

