<section class="page-head">
    <div class="wrap">
        @isset($crumb)<p class="crumbs"><a href="{{ route('marketing.home') }}">Home</a> / {{ $crumb }}</p>@endisset
        @isset($eyebrow)<p class="eyebrow">{{ $eyebrow }}</p>@endisset
        <h1>{!! $heading !!}</h1>
        @isset($lead)<p class="lead">{{ $lead }}</p>@endisset
        @isset($actions)<div class="hero-actions">{!! $actions !!}</div>@endisset
    </div>
</section>
