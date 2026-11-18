{{-- The one Light / Dark switch (public/js/theme.js). The icon shows the mode you would switch to. --}}
<button type="button" class="btn {{ $btnClass ?? 'btn-light' }} btn-icon" data-theme-toggle id="{{ $id ?? 'themeToggleBtn' }}" title="{{ __('Switch to dark mode') }}" aria-label="{{ __('Switch to dark mode') }}" aria-pressed="false">
    <i class="bi bi-moon-stars-fill fs-6" data-theme-icon></i>
</button>
