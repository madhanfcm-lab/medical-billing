@php
    // A genuine screenshot of the running application in a browser-style frame. Missing optional files render nothing.
    $file = public_path('img/product/'.$shot.'.webp');
    $size = is_file($file) ? (@getimagesize($file) ?: [1600, 1000]) : [1600, 1000];
@endphp
@if (is_file($file))
<figure class="frame {{ $class ?? '' }}">
    <div class="frame-bar" aria-hidden="true"><i></i><i></i><i></i>@isset($label)<span>{{ $label }}</span>@endisset</div>
    <img src="{{ asset('img/product/'.$shot.'.webp') }}" width="{{ $size[0] }}" height="{{ $size[1] }}" alt="{{ $alt }}" @if (! empty($eager)) fetchpriority="high" @elseif (empty($noLazy)) loading="lazy" decoding="async" @endif>
</figure>
@endif
