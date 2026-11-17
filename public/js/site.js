/* Public website behaviour. Plain JavaScript, no framework; every page works without it. */
(function () {
    'use strict';
    const $ = (s, c) => (c || document).querySelector(s);
    const $$ = (s, c) => Array.from((c || document).querySelectorAll(s));

    /* ---- header: shadow once scrolled, mobile menu ---- */
    const header = $('#header'), nav = $('#nav'), btn = $('#menuBtn');
    const onScroll = () => header && header.classList.toggle('scrolled', window.scrollY > 8);
    onScroll(); window.addEventListener('scroll', onScroll, { passive: true });
    if (btn && nav) {
        const set = open => { nav.classList.toggle('open', open); btn.setAttribute('aria-expanded', String(open)); btn.querySelector('i').className = open ? 'bi bi-x-lg' : 'bi bi-list'; document.body.style.overflow = open ? 'hidden' : ''; };
        btn.addEventListener('click', () => set(!nav.classList.contains('open')));
        nav.addEventListener('click', e => { if (e.target.closest('a')) set(false); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') set(false); });
        window.addEventListener('resize', () => { if (window.innerWidth > 1180) set(false); });
    }

    /* ---- reveal as sections scroll into view ---- */
    const items = $$('.reveal');
    if ('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const io = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } }), { threshold: .1, rootMargin: '0px 0px -40px 0px' });
        items.forEach(el => io.observe(el));
    } else { items.forEach(el => el.classList.add('in')); }

    /* ---- "Book with Dr X" fills in the message ---- */
    document.addEventListener('click', e => {
        const d = e.target.closest('[data-doctor]');
        const msg = d && $('[data-enquiry-form] textarea[name=message]');
        if (msg && !msg.value) msg.value = 'I would like to see ' + d.dataset.doctor + '.';
    });

    /* ---- calendar on the date fields ---- */
    if (window.flatpickr) {
        $$('input[type=date]').forEach(input => flatpickr(input, {
            dateFormat: 'Y-m-d', altInput: true, altFormat: 'D, d M Y', minDate: 'today', disableMobile: true, defaultDate: input.value || null,
            onReady(sel, str, fp) { fp.altInput.classList.add('input'); fp.altInput.placeholder = 'Choose a date'; fp.altInput.setAttribute('readonly', 'readonly'); fp.altInput.style.cursor = 'pointer'; const l = $('label[for=' + input.id + ']'); if (l) { fp.altInput.id = input.id + '-view'; l.setAttribute('for', fp.altInput.id); } },
        }));
    }

    /* ---- enquiry forms: send without leaving the page (the plain form still works without JavaScript) ---- */
    $$('[data-enquiry-wrap]').forEach(wrap => {
        const form = $('[data-enquiry-form]', wrap), done = $('[data-enquiry-done]', wrap), formError = $('[data-form-error]', form);
        const phone = $('input[name=phone]', form), button = $('button[type=submit]', form);
        phone && phone.addEventListener('input', () => { phone.value = phone.value.replace(/\D/g, '').slice(0, 10); });

        const clear = () => { $$('[data-err]', form).forEach(el => { el.textContent = ''; }); $$('.err', form).forEach(el => { el.classList.remove('err'); el.removeAttribute('aria-invalid'); }); formError.textContent = ''; };
        const show = errors => Object.entries(errors).forEach(([field, msgs]) => {
            const slot = $('[data-err="' + field + '"]', form), input = $('[name="' + field + '"]', form);
            if (slot) slot.textContent = msgs[0]; else formError.textContent = msgs[0];
            if (input) { input.classList.add('err'); input.setAttribute('aria-invalid', 'true'); if (slot) { slot.id = slot.id || (form.id || 'enq') + '-' + field + '-err'; slot.setAttribute('role', 'alert'); input.setAttribute('aria-describedby', slot.id); } }
        });

        form.addEventListener('submit', async e => {
            e.preventDefault(); clear();
            const errs = {};
            if (($('input[name=name]', form).value || '').trim().length < 2) errs.name = ['Please tell us your name.'];
            if (!/^[6-9]\d{9}$/.test(phone.value)) errs.phone = ['Enter a valid 10-digit mobile number.'];
            if (Object.keys(errs).length) { show(errs); form.dispatchEvent(new CustomEvent('enquiry:errors')); const f = $('.err', form); f && f.focus(); return; }

            const label = $('span', button), original = label.textContent;
            button.disabled = true; button.classList.add('is-loading'); label.textContent = 'Sending…';
            try {
                const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                const data = await res.json().catch(() => ({}));
                if (res.status === 422) { show(data.errors || {}); form.dispatchEvent(new CustomEvent('enquiry:errors')); if (data.message && !data.errors) formError.textContent = data.message; return; }
                if (res.status === 429) { formError.textContent = 'You have sent a few requests already. Please wait a minute, or call us.'; return; }
                if (!res.ok || !data.success) { formError.textContent = data.message || 'Something went wrong. Please call us and we will help.'; return; }
                $('[data-done-text]', done).textContent = data.message;
                const wa = $('[data-done-wa]', done); if (wa && data.whatsapp_url) wa.href = data.whatsapp_url;
                form.style.display = 'none'; done.classList.add('show'); window.toast && window.toast('Request received. We will call you to confirm.');
                done.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } catch (err) {
                formError.textContent = 'We could not reach the server. Please check your connection, or call us.'; window.toast && window.toast('We could not send that. Please check your connection or call us.', 'error');
            } finally { button.disabled = false; button.classList.remove('is-loading'); label.textContent = original; }
        });
    });

    /* ---- gallery: filter and lightbox ---- */
    const box = $('#lightbox'), links = () => $$('[data-lightbox]').filter(a => a.style.display !== 'none');
    if (box) {
        let index = 0;
        const img = $('img', box), cap = $('figcaption', box);
        const open = i => { const l = links(); if (!l.length) return; index = (i + l.length) % l.length; img.src = l[index].href; img.alt = l[index].dataset.caption || ''; cap.textContent = l[index].dataset.caption || ''; box.classList.add('open'); document.body.style.overflow = 'hidden'; };
        const close = () => { box.classList.remove('open'); document.body.style.overflow = ''; };
        document.addEventListener('click', e => { const a = e.target.closest('[data-lightbox]'); if (a) { e.preventDefault(); open(links().indexOf(a)); } });
        $('.x', box).addEventListener('click', close);
        $('.prev', box).addEventListener('click', () => open(index - 1));
        $('.next', box).addEventListener('click', () => open(index + 1));
        box.addEventListener('click', e => { if (e.target === box) close(); });
        document.addEventListener('keydown', e => { if (!box.classList.contains('open')) return; if (e.key === 'Escape') close(); if (e.key === 'ArrowLeft') open(index - 1); if (e.key === 'ArrowRight') open(index + 1); });
    }
    $$('[data-filter]').forEach(tab => tab.addEventListener('click', () => {
        $$('[data-filter]').forEach(t => t.setAttribute('aria-pressed', String(t === tab)));
        $$('[data-lightbox][data-cat]').forEach(a => { a.style.display = (tab.dataset.filter === 'all' || a.dataset.cat === tab.dataset.filter) ? '' : 'none'; });
    }));

    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---- sections and cards fade up as they scroll into view (not for people who ask for less motion) ---- */
    if (!calm && 'IntersectionObserver' in window) {
        const groups = ['.facts-card', '.head', '.head-row', '.cards', '.team', '.posts', '.steps', '.why', '.resources', '.revs', '.stats', '.btabs', '.strip', '.faq', '.gcard'];
        const io2 = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) { en.target.classList.add('in'); io2.unobserve(en.target); } }), { threshold: .08, rootMargin: '0px 0px -30px 0px' });
        groups.forEach(sel => $$(sel).forEach(g => {
            const kids = /cards|team|posts|steps|why|resources|revs|stats/.test(sel) ? Array.from(g.children) : [g];
            kids.forEach((k, n) => { if (k.classList.contains('reveal')) return; k.classList.add('reveal'); k.style.setProperty('--d', Math.min(n, 6) * .08 + 's'); io2.observe(k); });
        }));
    }

    /* ---- numbers count up once ---- */
    $$('[data-count]').forEach(el => {
        const dec = parseInt(el.dataset.decimals || '0', 10), end = parseFloat(el.dataset.count) || 0, fmt = v => dec ? v.toFixed(dec) : Math.round(v).toLocaleString('en-IN'); if (calm || !('IntersectionObserver' in window)) { el.textContent = fmt(end); return; }
        const io3 = new IntersectionObserver(es => es.forEach(en => { if (!en.isIntersecting) return; io3.disconnect(); const t0 = performance.now(); const tick = t => { const k = Math.min(1, (t - t0) / 900); el.textContent = fmt(end * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(tick); }; requestAnimationFrame(tick); }), { threshold: .4 });
        el.textContent = fmt(0); io3.observe(el);
    });

    /* ---- tabs (branches) ---- */
    $$('[data-tabs]').forEach(box => {
        const tabs = $$('[data-tab]', box), panels = $$('[data-panel]', box); if (tabs.length < 2) return;
        const pick = (i, focus) => { tabs.forEach((t, n) => { t.setAttribute('aria-selected', String(n === i)); t.tabIndex = n === i ? 0 : -1; panels[n].hidden = n !== i; }); if (focus) tabs[i].focus(); };
        tabs.forEach((t, i) => { t.addEventListener('click', () => pick(i)); t.addEventListener('keydown', e => { const k = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key]; if (k === undefined) return; e.preventDefault(); pick((k + tabs.length) % tabs.length, true); }); });
        pick(0);
    });

    /* ---- treatment filter ---- */
    $$('[data-filter-group]').forEach(group => {
        const pills = $$('[data-cat-filter]', group), items = $$('[data-cat]', group.parentElement);
        pills.forEach(p => p.addEventListener('click', () => { pills.forEach(x => x.setAttribute('aria-pressed', String(x === p))); items.forEach(it => { it.hidden = !(p.dataset.catFilter === 'all' || it.dataset.cat === p.dataset.catFilter); }); }));
    });

    /* ---- booking steps ---- */
    $$('form[data-steps]').forEach(form => {
        const steps = $$('[data-step]', form), dots = $$('[data-dot]'), back = $('[data-back]', form), next = $('[data-next]', form), submit = $('[data-submit]', form), sum = $('[data-summary]', form);
        let at = 0;
        const label = name => { const r = $('[name="' + name + '"]:checked', form) || $('[name="' + name + '"]', form); return r ? (r.dataset.label || r.value) : ''; };
        const render = () => {
            steps.forEach((s, i) => { s.hidden = i !== at; });
            dots.forEach((d, i) => { d.classList.toggle('done', i < at); if (i === at) d.setAttribute('aria-current', 'step'); else d.removeAttribute('aria-current'); });
            back.hidden = at === 0; next.hidden = at === steps.length - 1; submit.hidden = at !== steps.length - 1;
            if (at === steps.length - 1 && sum) { const d = $('[name=preferred_date]', form); const alt = d && d._flatpickr ? d._flatpickr.altInput.value : ''; sum.innerHTML = '<b>Your request</b><ul>' + [['Branch', label('branch_id')], ['Treatment', label('treatment') || 'Check-up / not sure'], ['Date', alt || 'Any day'], ['Time', label('time_slot') || 'Any time']].map(r => '<li><span>' + r[0] + '</span>' + r[1].replace(/</g, '&lt;') + '</li>').join('') + '</ul>'; }
            const focusEl = $('input, select, textarea', steps[at]); if (at > 0 && focusEl) focusEl.focus({ preventScroll: true });
        };
        next.addEventListener('click', () => { if (at < steps.length - 1) { at++; render(); form.closest('[data-enquiry-wrap]').scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' }); } });
        back.addEventListener('click', () => { if (at > 0) { at--; render(); } });
        form.addEventListener('enquiry:errors', () => { const bad = $('[data-err]:not(:empty)', form); const i = bad ? steps.findIndex(s => s.contains(bad)) : -1; if (i >= 0) { at = i; render(); } });
        form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && at < steps.length - 1) { e.preventDefault(); next.click(); } });
        $$('.choice input', form).forEach(r => r.addEventListener('change', () => $$('input[name="' + r.name + '"]', form).forEach(x => x.closest('.choice').classList.toggle('on', x.checked))));
        $$('.choice input:checked', form).forEach(r => r.closest('.choice').classList.add('on'));
        render();
    });

    /* ==== theme: light / dark, glass pointer light, parallax and other effects ==== */
    const root = document.documentElement, level = () => root.dataset.motion || 'full', full = () => level() === 'full' && !calm;

    window.toast = (message, type) => {
        const box = $('#toasts'); if (!box) return;
        const t = document.createElement('div'); t.className = 'toast' + (type === 'error' ? ' err' : ''); t.setAttribute('role', type === 'error' ? 'alert' : 'status');
        t.innerHTML = '<i class="bi ' + (type === 'error' ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill') + '" aria-hidden="true"></i><span></span>'; $('span', t).textContent = message;
        box.appendChild(t); setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 400); }, 4500);
    };

    const sw = $('[data-theme-switch]');
    if (sw) {
        const btn = $('[data-theme-btn]', sw), menu = $('.theme-menu', sw), items = $$('[data-set-theme]', menu);
        const pref = () => { try { return localStorage.getItem('site-theme'); } catch (e) { return null; } } , current = () => pref() || root.dataset.mode || 'system';
        const isDark = p => p === 'dark' || (p === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
        const mark = () => items.forEach(b => b.setAttribute('aria-checked', String(b.dataset.setTheme === current())));
        const close = () => { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); };
        const apply = (p, x, y) => {
            try { localStorage.setItem('site-theme', p); } catch (e) { /* private mode: it still works for this page */ }
            const set = () => { root.dataset.theme = isDark(p) ? 'dark' : 'light'; root.dataset.pref = p; mark(); };
            if (document.startViewTransition && full()) {
                root.style.setProperty('--tx', x + 'px'); root.style.setProperty('--ty', y + 'px'); root.classList.add('theme-vt');
                document.startViewTransition(set).finished.finally(() => root.classList.remove('theme-vt'));
            } else set();
        };
        btn.addEventListener('click', () => { const open = menu.hidden; menu.hidden = !open; btn.setAttribute('aria-expanded', String(open)); if (open) { mark(); (items.find(b => b.getAttribute('aria-checked') === 'true') || items[0]).focus(); } });
        items.forEach((b, i) => { b.addEventListener('click', () => { const r = btn.getBoundingClientRect(); apply(b.dataset.setTheme, r.left + r.width / 2, r.top + r.height / 2); close(); btn.focus(); }); b.addEventListener('keydown', e => { if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); } if (e.key === 'ArrowUp') { e.preventDefault(); items[(i + items.length - 1) % items.length].focus(); } }); });
        document.addEventListener('click', e => { if (!sw.contains(e.target)) close(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { close(); btn.focus(); } });
        matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => { if (current() === 'system') root.dataset.theme = isDark('system') ? 'dark' : 'light'; });
        mark();
    }

    /* the light on glass and the glow on cards follow the pointer (mouse only, full motion only) */
    if (matchMedia('(hover: hover) and (pointer: fine)').matches) {
        document.addEventListener('pointermove', e => {
            if (!full()) return;
            const g = e.target.closest('.glass'); if (g) { const r = g.getBoundingClientRect(); g.style.setProperty('--mx', (e.clientX - r.left) + 'px'); g.style.setProperty('--my', (e.clientY - r.top) + 'px'); }
            const c = e.target.closest('.card-t, .doc, .post, .why-item'); if (c) { const r = c.getBoundingClientRect(); c.style.setProperty('--sx', (e.clientX - r.left) + 'px'); c.style.setProperty('--sy', (e.clientY - r.top) + 'px'); }
        }, { passive: true });
    }

    /* hero: gentle photo parallax, and the colour mesh rests while the hero is off screen */
    const hero = $('.hero');
    if (hero && 'IntersectionObserver' in window) {
        const bg = $('.hero-bg', hero); let seen = true, tick = false;
        new IntersectionObserver(es => { seen = es[0].isIntersecting; hero.classList.toggle('is-off', !seen); }, { threshold: 0 }).observe(hero);
        window.addEventListener('scroll', () => { if (!bg || !seen || !full() || tick) return; tick = true; requestAnimationFrame(() => { bg.style.setProperty('--py', Math.min(window.scrollY * 0.07, 36) + 'px'); tick = false; }); }, { passive: true });
    }

    /* images fade in once loaded (and shimmer until then) */
    $$('.card-t .media, .post .media, .doc .photo, .t-hero-img, .about-media .photo').forEach(box => {
        const img = $('img', box); if (!img) { box.classList.add('is-loaded'); return; }
        const done = () => box.classList.add('is-loaded'); img.complete ? done() : (img.addEventListener('load', done), img.addEventListener('error', done));
    });
    if (full() && 'IntersectionObserver' in window) {
        const wipe = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) { en.target.classList.add('in'); wipe.unobserve(en.target); } }), { threshold: .15 });
        $$('.about-media .photo, .t-hero-img').forEach(el => { el.classList.add('wipe'); wipe.observe(el); });
        $$('.gscore').forEach(el => wipe.observe(el));
    }

    /* "Simple from the first call": a gold line fills with your scroll and the steps light up in turn */
    $$('.steps').forEach(box => {
        const kids = Array.from(box.children), line = document.createElement('div'); line.className = 'steps-line'; line.setAttribute('aria-hidden', 'true'); line.innerHTML = '<i></i>'; box.prepend(line);
        const paint = () => { const r = box.getBoundingClientRect(), p = full() ? Math.max(0, Math.min(1, (innerHeight * .8 - r.top) / (r.height + innerHeight * .2))) : 1; box.style.setProperty('--p', p.toFixed(3)); kids.forEach((k, i) => { if (k.classList.contains('step')) k.classList.toggle('on', !full() || p >= (i + .6) / (kids.length - 1 + .6) - .08); }); };
        let tick = false; window.addEventListener('scroll', () => { if (tick) return; tick = true; requestAnimationFrame(() => { paint(); tick = false; }); }, { passive: true }); paint();
    });

    /* tabs and filters: one pill slides to the chosen button */
    $$('[data-pill]').forEach(group => {
        const ind = document.createElement('span'); ind.className = 'pill-ind'; ind.setAttribute('aria-hidden', 'true'); group.prepend(ind);
        const place = () => { const on = $('[aria-selected="true"], [aria-pressed="true"]', group); if (!on) return; ind.style.width = on.offsetWidth + 'px'; ind.style.height = on.offsetHeight + 'px'; ind.style.transform = 'translate(' + on.offsetLeft + 'px,' + on.offsetTop + 'px)'; group.classList.add('has-ind'); };
        new MutationObserver(place).observe(group, { attributes: true, subtree: true, attributeFilter: ['aria-selected', 'aria-pressed'] });
        window.addEventListener('resize', place); (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(place); place();
    });

    /* FAQ answers glide open and shut */
    $$('.faq details').forEach(d => {
        const sum = $('summary', d), ans = $('.ans', d); if (!sum || !ans) return;
        sum.addEventListener('click', e => {
            if (!full() || !ans.animate) return; e.preventDefault();
            if (d.open) { const h = ans.offsetHeight; ans.animate({ height: [h + 'px', '0px'], opacity: [1, 0] }, { duration: 240, easing: 'ease' }).onfinish = () => { d.open = false; }; }
            else { d.open = true; const h = ans.offsetHeight; ans.animate({ height: ['0px', h + 'px'], opacity: [0, 1] }, { duration: 260, easing: 'ease' }); }
        });
    });

    /* booking form: a tick beside a field that is right, and a spinner on the button while it sends */
    $$('[data-enquiry-form]').forEach(form => {
        const check = el => { const f = el.closest('.field'); if (!f) return; const v = el.value.trim(), ok = el.name === 'name' ? v.length >= 2 : el.name === 'phone' ? /^[6-9]\d{9}$/.test(v) : false; f.classList.toggle('ok', ok); };
        $$('input[name=name], input[name=phone]', form).forEach(el => { el.addEventListener('blur', () => check(el)); el.addEventListener('input', () => { if (el.closest('.field').classList.contains('ok')) check(el); }); });
    });

    /* ---- before / after slider: drag, touch or use the arrow keys on the handle ---- */
    $$('[data-ba]').forEach(ba => { const r = $('.ba-range', ba); r.addEventListener('input', () => ba.style.setProperty('--pos', r.value + '%')); });

    /* ---- count taps on call, WhatsApp, directions and e-mail links (no personal data is sent) ---- */
    document.addEventListener('click', e => {
        const a = e.target.closest('a[href]'); if (!a) return;
        const h = a.getAttribute('href') || '';
        const type = h.startsWith('tel:') ? 'call' : /^https?:\/\/(wa\.me|api\.whatsapp\.com)\//.test(h) ? 'whatsapp' : /google\.[a-z.]+\/maps|maps\.app\.goo\.gl/.test(h) ? 'directions' : h.startsWith('mailto:') ? 'email' : null;
        if (!type || !navigator.sendBeacon) return;
        const data = new FormData(); data.append('type', type); data.append('path', location.pathname);
        navigator.sendBeacon('/track', data);
    });
})();
