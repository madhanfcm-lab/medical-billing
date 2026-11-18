{{-- Light / Dark, applied before anything paints so the page never flashes the wrong mode. Stored value: clinic_theme = light | dark (anything else means light). --}}
<script>(function(){try{var m=localStorage.getItem('clinic_theme')==='dark'?'dark':'light',r=document.documentElement;r.setAttribute('data-theme',m);r.setAttribute('data-bs-theme',m)}catch(e){}})()</script>
