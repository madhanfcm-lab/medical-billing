<article class="post reveal">
    <div class="media">
        @if ($a->image_path)
            <img src="{{ \App\Support\SiteImages::url($a->image_path) }}" srcset="{{ \App\Support\SiteImages::srcset($a->image_path) }}" sizes="(min-width: 900px) 380px, 100vw" alt="{{ $a->title }}" width="640" height="400" loading="lazy" decoding="async">
        @else
            <div style="width:100%;height:100%;background:linear-gradient(135deg, var(--teal-900), var(--teal-800));display:grid;place-items:center;color:var(--gold)">
                <i class="bi bi-journal-medical" style="font-size:2.5rem;opacity:.7"></i>
            </div>
        @endif
    </div>
    <div class="body">
        <span class="when"><i class="bi bi-calendar3"></i> {{ __(':v1 · :v2 min read', ['v1' => $a->published_at->translatedFormat('d M Y'), 'v2' => $a->reading_minutes]) }}</span>
        <h3><a href="{{ route('site.article', $a->slug) }}">{{ $a->title }}</a></h3>
        <p>{{ $a->excerpt }}</p>
        <a class="more" href="{{ route('site.article', $a->slug) }}">{{ __('Read article') }} <i class="bi bi-arrow-right"></i></a>
    </div>
</article>

