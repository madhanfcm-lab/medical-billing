/* Phase 10A: small mobile behaviours. No visible text or business logic here. */
(function () {
    'use strict';

    // 1. Lock page scrolling behind the open menu drawer (below the desktop breakpoint only; CSS ignores it otherwise).
    var sidebar = document.getElementById('sidebar');
    if (sidebar && window.MutationObserver) {
        new MutationObserver(function () {
            document.documentElement.classList.toggle('mobile-menu-open', sidebar.classList.contains('open') && window.innerWidth < 992);
        }).observe(sidebar, { attributes: true, attributeFilter: ['class'] });
    }

    // 2. Correct on-screen keyboards. Only adds inputmode / autocomplete hints to fields that do not set them.
    var RULES = [
        [/phone|mobile|whatsapp|contact_no/i, { inputmode: 'tel', autocomplete: 'tel' }],
        [/email/i, { inputmode: 'email' }],
        [/pincode|pin_code|postal|zip/i, { inputmode: 'numeric' }],
        [/amount|price|cost|rate|qty|quantity|discount|salary|paid|balance|fee/i, { inputmode: 'decimal' }],
    ];
    function hint(root) {
        (root || document).querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]):not([type=date]):not([type=time]):not([type=password])').forEach(function (el) {
            if (el.dataset.mobileHinted) return;
            el.dataset.mobileHinted = '1';
            var key = (el.name || '') + ' ' + (el.id || '');
            if (el.type === 'number') {
                if (!el.hasAttribute('inputmode')) el.setAttribute('inputmode', /^\d+$/.test(el.getAttribute('step') || '1') ? 'numeric' : 'decimal');
                return;
            }
            if (el.type === 'email' || el.type === 'tel' || el.type === 'search' || el.type === 'url') return;
            for (var i = 0; i < RULES.length; i++) {
                if (RULES[i][0].test(key)) {
                    Object.keys(RULES[i][1]).forEach(function (a) { if (!el.hasAttribute(a)) el.setAttribute(a, RULES[i][1][a]); });
                    break;
                }
            }
        });
    }
    var queued = false;
    function schedule() {
        if (queued) return;
        queued = true;
        setTimeout(function () { queued = false; hint(); }, 150);
    }
    document.addEventListener('DOMContentLoaded', function () {
        hint();
        if (window.MutationObserver) new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
    });
})();
