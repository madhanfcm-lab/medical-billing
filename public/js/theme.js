/**
 * Light / Dark: the one display setting of the product (staff app, patient portal, sign-in and error pages).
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
        initStyle();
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

    /* ----------------------------------------------------------------------------------------------------------------------------------
     * Visual style (public/css/themes.css). Separate from Light / Dark. Three states:
     *   saved    - the signed-in user's choice (stored on the account), or this device's choice on pages with no account (clinic_style);
     *   preview  - a temporary look for this tab only (sessionStorage), with a bar to apply or leave it;
     *   none     - the original design ("classic").
     * Markup: [data-style-val=ID] elements are picker items; add data-style-preview to preview on click, data-style-apply to apply on click.
     * ---------------------------------------------------------------------------------------------------------------------------------- */
    var SKEY = 'clinic_style', PKEY = 'clinic_style_preview', root = document.documentElement;

    function styleNames() {
        var out = {};
        document.querySelectorAll('[data-style-val]').forEach(function (el) {
            var n = el.getAttribute('data-style-name'); if (n) out[el.getAttribute('data-style-val')] = n;
        });
        return out;
    }
    function savedStyle() { return root.getAttribute('data-style-saved') || ''; }
    function shownStyle() { return root.getAttribute('data-style') || ''; }
    function norm(id) { return !id || id === 'classic' ? '' : id; }

    function paint() {
        var shown = shownStyle(), saved = savedStyle(), previewing = shown !== saved;
        document.querySelectorAll('[data-style-val]').forEach(function (el) {
            var v = norm(el.getAttribute('data-style-val'));
            el.classList.toggle('is-active', v === saved);
            el.classList.toggle('is-previewing', previewing && v === shown);
            el.setAttribute('aria-pressed', v === shown ? 'true' : 'false');
        });
        var bar = document.getElementById('stylePreviewBar');
        if (previewing) {
            if (!bar) {
                bar = document.createElement('div');
                bar.id = 'stylePreviewBar'; bar.className = 'style-preview-bar'; bar.setAttribute('role', 'status');
                bar.innerHTML = '<span><i class="bi bi-eye me-1"></i>Previewing <strong data-pv-name></strong>. Not saved.</span>' +
                    '<button type="button" class="" data-pv-apply>Apply this style</button>' +
                    '<button type="button" class="" data-pv-exit>Back to my style</button>';
                document.body.appendChild(bar);
            }
            var names = styleNames();
            bar.querySelector('[data-pv-name]').textContent = names[shown] || shown;
        } else if (bar) {
            bar.remove();
        }
        try { window.dispatchEvent(new CustomEvent('clinic-theme-changed', { detail: { effective: root.getAttribute('data-theme'), isDark: root.getAttribute('data-theme') === 'dark', style: shown } })); } catch (e) {}
    }

    function setShown(id) {
        id = norm(id);
        if (id) { root.setAttribute('data-style', id); } else { root.removeAttribute('data-style'); }
    }
    function preview(id) {
        id = norm(id);
        if (id === savedStyle()) { return exitPreview(); }
        try { sessionStorage.setItem(PKEY, id || 'classic'); } catch (e) {}
        setShown(id); paint();
    }
    function exitPreview() {
        try { sessionStorage.removeItem(PKEY); } catch (e) {}
        setShown(savedStyle()); paint();
    }
    function applyStyle(id) {
        id = norm(id);
        try { sessionStorage.removeItem(PKEY); } catch (e) {}
        try { localStorage.setItem(SKEY, id); } catch (e) {}
        root.setAttribute('data-style-saved', id);
        setShown(id); paint();
        var url = window.CLINIC_STYLE_URL, tok = document.querySelector('meta[name="csrf-token"]');
        if (!url || !tok) { return; }   // no account on this page (sign-in, portal): the device remembers it
        fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': tok.content, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ style: id || 'classic' }) })
            .then(function (r) { if (!r.ok) { throw new Error('save failed'); } if (window.toastr) { window.toastr.success('Style saved to your account.'); } })
            .catch(function () { if (window.toastr) { window.toastr.error('Could not save the style to your account. It is applied on this device.'); } });
    }

    function initStyle() {
        paint();
        document.addEventListener('click', function (e) {
            var t = e.target.closest && e.target.closest('[data-pv-apply], [data-pv-exit], [data-style-apply], [data-style-preview]');
            if (!t) { return; }
            var holder = t.closest('[data-style-val]'), id = holder ? holder.getAttribute('data-style-val') : null;
            if (t.hasAttribute('data-pv-apply')) { e.preventDefault(); return applyStyle(shownStyle()); }
            if (t.hasAttribute('data-pv-exit')) { e.preventDefault(); return exitPreview(); }
            if (id === null) { return; }
            e.preventDefault(); e.stopPropagation();
            if (t.hasAttribute('data-style-apply')) { applyStyle(id); } else { preview(id); }
        });
        document.addEventListener('keydown', function (e) {
            var card = e.target.closest && e.target.closest('.style-card[data-style-val]');
            if (card && (e.key === 'Enter' || e.key === ' ') && e.target === card) { e.preventDefault(); preview(card.getAttribute('data-style-val')); }
        });
    }

    window.ClinicTheme = {
        apply: function (mode) { apply(mode, true); },
        getPreference: saved,
        style: function () { return shownStyle() || 'classic'; },
        previewStyle: preview,
        applyStyle: applyStyle,
        getEffective: saved,
        init: init
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
