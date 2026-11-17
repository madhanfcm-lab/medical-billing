<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16x16.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
<link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
@include('partials.i18n-head')
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.css" rel="stylesheet">
<link href="{{ asset('css/app.css').'?v='.@filemtime(public_path('css/app.css')) }}" rel="stylesheet">
@foreach (glob(public_path('css/modules/*.css')) ?: [] as $moduleCss)
<link href="{{ asset('css/modules/'.basename($moduleCss)).'?v='.@filemtime($moduleCss) }}" rel="stylesheet">
@endforeach
<script>
try {
    (function () {
        var t = localStorage.getItem('clinic_theme') || 'system';
        var isDarkSys = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        var effective = t === 'system' ? (isDarkSys ? 'dark' : 'light') : t;
        var isDark = effective === 'dark' || effective === 'navy' || effective === 'emerald' || effective === 'ambient';
        document.documentElement.setAttribute('data-theme', effective);
        document.documentElement.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');
    })();
} catch (e) {}
</script>
