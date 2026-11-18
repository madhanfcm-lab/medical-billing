{{-- The clinic's logo: the one uploaded under Settings, or the clinic name as a wordmark until one is uploaded (no other brand's logo is ever shown). --}}
@if (logo_url())
<img class="logo-img" src="{{ logo_url() }}" alt="{{ $clinic ?? config('app.name') }}" width="160" height="48" loading="eager">
@else
<span class="logo-wordmark" style="font-weight:700;font-size:1.25rem;letter-spacing:.01em;line-height:1.1">{{ $clinic ?? config('app.name') }}</span>
@endif
