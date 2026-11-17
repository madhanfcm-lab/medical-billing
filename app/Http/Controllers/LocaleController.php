<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/** Phase 9: the language switcher. Works signed out (session + cookie) and signed in (also saved on the login). */
class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', 'string', Rule::in(Locales::codes())]]);
        $locale = $data['locale'];

        $request->session()->put('locale', $locale);
        Cookie::queue(config('i18n.cookie'), $locale, 60 * 24 * 365);

        // Only the language preference is written: no audit noise, no timestamps touched.
        auth()->user()?->forceFill(['locale' => $locale])->saveQuietly();
        if (auth('patient')->check()) {
            auth('patient')->user()->forceFill(['locale' => $locale])->saveQuietly();
        }

        return back();
    }
}
