{{-- The clinic's logo: the one uploaded under Settings, or the bundled brand logo until one is uploaded. --}}
@php $isLight = $light ?? false; $logoSrc = logo_url() ?: ($isLight ? asset('images/brand/logo-wide-light.png') : asset('images/brand/logo-wide.png')); @endphp
<img class="logo-img {{ $isLight && ! logo_url() ? 'logo-img-light' : '' }}" src="{{ $logoSrc }}" alt="{{ $clinic ?? config('app.name') }}" width="160" height="48" loading="eager">
