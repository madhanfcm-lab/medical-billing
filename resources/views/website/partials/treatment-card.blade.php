<article class="card-t" @if ($t->category ?? null) data-cat="{{ $t->category }}" @endif>
    <div class="media" style="view-transition-name: tr-{{ $t->slug }}">
        @if ($t->image)<img src="{{ $t->image }}" alt="{{ $t->title }}" width="900" height="560" loading="lazy" decoding="async">@else<div class="ph" aria-hidden="true"><i class="bi {{ $t->icon }}"></i></div>@endif
    </div>
    @if ($t->tag)<span class="tag">{{ $t->tag }}</span>@endif
    <div class="body">
        <h3>{{ $t->title }}</h3>
        <p>{{ $t->summary }}</p>
        <a href="{{ route('site.treatment', $t->slug) }}" class="more">{{ __('Learn more') }} <i class="bi bi-arrow-right"></i></a>
    </div>
</article>
