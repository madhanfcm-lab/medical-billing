{{-- Look of the patient portal, sign-in and error pages: fonts, the no-flash Light/Dark script and the switcher script. The colours are static tokens in public/css/site.css. --}}
@include('partials.theme-boot')
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Inter:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&family=Newsreader:wght@500;600&display=swap" rel="stylesheet">
<script src="{{ asset('js/theme.js') }}?v={{ @filemtime(public_path('js/theme.js')) }}" defer></script>
