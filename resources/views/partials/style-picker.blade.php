{{-- Quick visual-style menu (public/js/theme.js). Picking a style PREVIEWS it instantly in this tab; the bar at the bottom of the page applies it. --}}
<div class="dropdown">
    <button type="button" class="btn {{ $btnClass ?? 'btn-light' }} btn-icon" id="{{ $id ?? 'stylePickerBtn' }}" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="{{ __('Visual style') }}" aria-label="{{ __('Visual style') }}"><i class="bi bi-palette2 fs-6"></i></button>
    <div class="dropdown-menu dropdown-menu-end p-2 style-menu" style="min-width:280px">
        <div class="px-2 pb-1 small text-muted text-uppercase fw-semibold">{{ __('Visual style') }}</div>
        @foreach (ui_styles() as $sid => $st)
            <button type="button" class="dropdown-item d-flex align-items-center gap-2 rounded py-2" data-style-val="{{ $sid }}" data-style-name="{{ $st['name'] }}" data-style-preview>
                <span class="style-dots" aria-hidden="true">@foreach (array_slice($st['swatches'], 0, 3) as $c)<i style="background:{{ $c }}"></i>@endforeach</span>
                <span class="lh-sm"><span class="d-block fw-semibold small">{{ $st['name'] }}</span><span class="d-block text-muted" style="font-size:.72rem">{{ $st['tagline'] }}</span></span>
                <i class="bi bi-check-lg ms-auto style-check"></i>
            </button>
        @endforeach
        @auth
            <div class="dropdown-divider"></div>
            <a class="dropdown-item small rounded" href="{{ route('profile.edit') }}#appearance"><i class="bi bi-sliders me-1"></i>{{ __('Compare and apply in Profile') }}</a>
        @endauth
    </div>
</div>
