@php $__ts = app(\App\Services\ThemeService::class); @endphp
<style id="theme-vars">{!! $__ts->css($__ts->safeSettings()) !!}</style>
