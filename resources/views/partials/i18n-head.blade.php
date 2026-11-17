{{-- Phase 9: the font that carries the active script (Tamil / Devanagari), loaded only when that language is on. English adds nothing. --}}
@if ($i18nFont = \App\Support\Locales::font())
<link href="https://fonts.googleapis.com/css2?family={{ str_replace(' ', '+', $i18nFont) }}:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>html[lang="{{ app()->getLocale() }}"] body, html[lang="{{ app()->getLocale() }}"] button, html[lang="{{ app()->getLocale() }}"] input, html[lang="{{ app()->getLocale() }}"] select, html[lang="{{ app()->getLocale() }}"] textarea { font-family: 'Inter', '{{ $i18nFont }}', 'Nirmala UI', sans-serif; }</style>
@endif
