{{-- Phase 9: language switcher for the public website and the patient portal (they do not load Bootstrap JS, so this is a plain form). --}}
<form method="POST" action="{{ route('locale.switch') }}" class="i18n-site-switcher" style="display:inline-flex;align-items:center;gap:6px;margin:0">@csrf
    <label for="i18nSiteLocale" class="visually-hidden" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">{{ __('Language') }}</label>
    <i class="bi bi-translate" aria-hidden="true"></i>
    <select id="i18nSiteLocale" name="locale" onchange="this.form.submit()" style="background:transparent;color:inherit;border:1px solid currentColor;border-radius:8px;padding:4px 8px;font:inherit;font-size:.85rem;max-width:9.5rem">
        @foreach (\App\Support\Locales::all() as $code => $info)
            <option value="{{ $code }}" lang="{{ $code }}" @selected($code === \App\Support\Locales::current())>{{ $info['native'] }}</option>
        @endforeach
    </select>
    <noscript><button type="submit" style="font:inherit;font-size:.85rem">{{ __('Change') }}</button></noscript>
</form>
