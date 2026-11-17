{{-- Phase 9: language switcher. Posts to locale.switch, which saves the choice (session, cookie and, when signed in, the login). --}}
@php $cur = \App\Support\Locales::current(); @endphp
<div class="dropdown i18n-switcher">
    <button class="btn {{ $btnClass ?? 'btn-light' }} {{ ($compact ?? false) ? 'btn-icon' : '' }}" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('Language') }}" aria-label="{{ __('Language') }}">
        <i class="bi bi-translate"></i>@unless ($compact ?? false)<span class="d-none d-md-inline ms-1">{{ \App\Support\Locales::info($cur)['native'] }}</span>@endunless
    </button>
    <ul class="dropdown-menu dropdown-menu-end" style="min-width:170px">
        <li><h6 class="dropdown-header">{{ __('Language') }}</h6></li>
        @foreach (\App\Support\Locales::all() as $code => $info)
            <li>
                <form method="POST" action="{{ route('locale.switch') }}">@csrf
                    <input type="hidden" name="locale" value="{{ $code }}">
                    <button type="submit" class="dropdown-item d-flex justify-content-between align-items-center" lang="{{ $code }}" @if ($code === $cur) aria-current="true" @endif>
                        <span>{{ $info['native'] }}@if ($info['native'] !== $info['name']) <span class="text-muted small">({{ $info['name'] }})</span>@endif</span>
                        @if ($code === $cur)<i class="bi bi-check2 text-success ms-3"></i>@endif
                    </button>
                </form>
            </li>
        @endforeach
    </ul>
</div>
