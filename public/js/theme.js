/**
 * Light / Dark: the one display setting of the product (staff app, patient portal, public website, sign-in and error pages).
 * The choice is stored in localStorage under `clinic_theme` as `light` or `dark`; anything else (an old or unknown value) means light. The same snippet runs inline in every <head> (partials/theme-boot)
 * so the page never flashes the wrong mode; this file adds the switcher.
 *
 * Markup: any element with [data-theme-toggle] flips the mode (its icon child [data-theme-icon] shows the mode you would switch to);
 * .js-theme-card[data-theme-val] picks one (profile page).
 */
(function (window, document) {
    'use strict';

    var KEY = 'clinic_theme';

    function saved() {
        try {
            var v = localStorage.getItem(KEY);
            return v === 'dark' ? 'dark' : 'light';
        } catch (e) {
            return 'light';
        }
    }

    function apply(mode, persist) {
        mode = mode === 'dark' ? 'dark' : 'light';
        if (persist) {
            try { localStorage.setItem(KEY, mode); } catch (e) {}
        }
        var root = document.documentElement;
        root.setAttribute('data-theme', mode);
        root.setAttribute('data-bs-theme', mode);
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            var dark = mode === 'dark';
            btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
            var label = dark ? 'Switch to light mode' : 'Switch to dark mode';
            btn.setAttribute('title', label);
            btn.setAttribute('aria-label', label);
            var icon = btn.querySelector('[data-theme-icon]');
            if (icon) {
                icon.className = 'bi ' + (dark ? 'bi-sun-fill text-warning' : 'bi-moon-stars-fill') + ' fs-6';
                icon.setAttribute('data-theme-icon', '');
            }
        });
        document.querySelectorAll('.js-theme-card').forEach(function (card) {
            card.classList.toggle('is-active', card.getAttribute('data-theme-val') === mode);
        });
        try {
            window.dispatchEvent(new CustomEvent('clinic-theme-changed', { detail: { effective: mode, isDark: mode === 'dark' } }));
        } catch (e) {}
    }

    function init() {
        apply(saved(), false);
        document.addEventListener('keydown', function (e) {
            var card = e.target.closest && e.target.closest('.js-theme-card');
            if (card && (e.key === 'Enter' || e.key === ' ')) {
                e.preventDefault();
                apply(card.getAttribute('data-theme-val'), true);
            }
        });
        document.addEventListener('click', function (e) {
            var card = e.target.closest('.js-theme-card');
            if (card) {
                e.preventDefault();
                apply(card.getAttribute('data-theme-val'), true);
                return;
            }
            var btn = e.target.closest('[data-theme-toggle]');
            if (!btn) return;
            e.preventDefault();
            apply(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark', true);
        });
    }

    window.ClinicTheme = {
        apply: function (mode) { apply(mode, true); },
        getPreference: saved,
        getEffective: saved,
        init: init
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
