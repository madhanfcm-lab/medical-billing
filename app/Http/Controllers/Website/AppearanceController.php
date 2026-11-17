<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Services\ThemeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Website → Appearance: the colours, light/dark mode, liquid glass, shape, type and motion of the whole public website. */
class AppearanceController extends Controller
{
    public function __construct(private readonly ThemeService $theme) {}

    public function edit(): View
    {
        $s = $this->theme->settings();

        return view('website-admin.appearance', [
            'theme' => $s, 'report' => $this->theme->report($s), 'history' => $this->theme->history(), 'presets' => config('theme.presets'),
            'tones' => config('theme.tones'), 'radii' => config('theme.radius'), 'fonts' => config('theme.fonts'), 'zones' => config('theme.glass_zones'),
            'darkOwn' => filled($s['primary_dark']) || filled($s['accent_dark']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->theme->save($this->input($request), Auth::id());

        return back()->with('success', __('Appearance saved. Every page of the website now uses it.'));
    }

    /** The CSS and settings for a not-yet-saved choice, so the live preview and contrast check use the server's own maths. */
    public function preview(Request $request): JsonResponse
    {
        $s = $this->theme->clean($this->input($request));

        return response()->json(['css' => $this->theme->css($s), 'attrs' => $this->theme->htmlAttributes($s), 'font' => $this->theme->fontsUrl($s), 'report' => $this->theme->report($s)]);
    }

    public function reset(): RedirectResponse
    {
        $this->theme->save(config('theme.defaults'), Auth::id());

        return back()->with('success', __('Appearance reset to Navy & Gold.'));
    }

    public function restore(int $index): RedirectResponse
    {
        $entry = $this->theme->history()[$index] ?? abort(404);
        $this->theme->save($entry['theme'], Auth::id());

        return back()->with('success', __('Earlier appearance restored.'));
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $d = $request->validate([
            'preset' => ['nullable', 'string', 'max:40'], 'primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'tone' => ['required', 'in:'.implode(',', array_keys(config('theme.tones')))],
            'primary_dark' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'accent_dark' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'mode' => ['required', 'in:system,light,dark'], 'glass_intensity' => ['required', 'integer', 'min:0', 'max:100'],
            'glass_zones' => ['nullable', 'array'], 'glass_zones.*' => ['in:'.implode(',', array_keys(config('theme.glass_zones')))],
            'radius' => ['required', 'in:'.implode(',', array_keys(config('theme.radius')))], 'font' => ['required', 'in:'.implode(',', array_keys(config('theme.fonts')))],
            'motion' => ['required', 'in:full,subtle,off'],
        ], ['primary.regex' => 'Choose the primary colour with the colour picker.', 'accent.regex' => 'Choose the accent colour with the colour picker.']);

        $own = $request->boolean('dark_own');

        return $d + [
            'show_toggle' => $request->boolean('show_toggle'), 'glass' => $request->boolean('glass'), 'page_transitions' => $request->boolean('page_transitions'),
            'glass_zones' => $d['glass_zones'] ?? [], 'primary_dark' => $own ? ($d['primary_dark'] ?? null) : null, 'accent_dark' => $own ? ($d['accent_dark'] ?? null) : null,
        ];
    }
}
