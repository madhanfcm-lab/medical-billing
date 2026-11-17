{{-- The theme for pages that do not use the main layout (patient portal, error pages): fonts, tokens and the no-flash light/dark script. --}}
@php $__ts = app(\App\Services\ThemeService::class); $__t = $__ts->safeSettings(); @endphp
<script>(function(){try{var d=document.documentElement,pref=localStorage.getItem('site-theme')||d.getAttribute('data-mode')||'system',dark=pref==='dark'||(pref==='system'&&matchMedia('(prefers-color-scheme: dark)').matches);d.setAttribute('data-theme',dark?'dark':'light')}catch(e){}})()</script>
<link href="{{ $__ts->fontsUrl($__t) }}" rel="stylesheet">
