<section class="page-hero">
    <div class="wrap">
        <nav class="crumbs" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('home') }}">{{ __('Home') }}</a><i class="bi bi-chevron-right" style="font-size:.7rem"></i>@foreach (($trail ?? []) as $label => $url)<a href="{{ $url }}">{{ $label }}</a><i class="bi bi-chevron-right" style="font-size:.7rem"></i>@endforeach<span aria-current="page">{{ $current }}</span></nav>
        <h1>{!! $heading !!}</h1>
        @if (! empty($lead))<p class="lead">{{ $lead }}</p>@endif
    </div>
</section>
@php
    $__crumbs = array_merge(['Home' => url('/')], $trail ?? [], [$current => url()->current()]);
@endphp
<script type="application/ld+json">{!! json_encode(['@@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => collect($__crumbs)->map(fn ($u, $n) => ['name' => $n, 'item' => $u])->values()->map(fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name'], 'item' => $c['item']])->all()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
