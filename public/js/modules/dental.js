/* Dental module (Phase 2). Plain JS; every hook is a data-dental-* attribute or a #dental* id, so it does nothing on other pages. */
(function () {
    'use strict';

    const money = paise => '₹' + (paise / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };

    /* Show / hide the primary (milk) teeth in whichever chart a switch belongs to. */
    function bindPrimaryToggle(toggle, root) {
        if (!toggle) return;
        const apply = () => root.querySelectorAll('[data-dental-arch="primary"]').forEach(s => { s.hidden = !toggle.checked; });
        toggle.addEventListener('change', apply);
        apply();
    }

    /* ───────── The chart page ───────── */
    function initChart(root) {
        const data = JSON.parse(document.getElementById('dentalData').textContent || '{}');
        const panelEmpty = document.getElementById('dentalPanelEmpty');
        const panelTooth = document.getElementById('dentalPanelTooth');
        let current = null;

        bindPrimaryToggle(document.getElementById('dentalPrimaryToggle'), root);

        function select(tooth) {
            const t = data[tooth];
            if (!t) return;
            current = tooth;
            root.querySelectorAll('.dental-tooth').forEach(b => {
                const on = b.dataset.tooth === tooth;
                b.classList.toggle('is-selected', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            // a primary tooth is only visible when the primary teeth are shown
            if (t.primary) {
                const sw = document.getElementById('dentalPrimaryToggle');
                if (sw && !sw.checked) { sw.checked = true; sw.dispatchEvent(new Event('change')); }
            }
            panelEmpty.hidden = true;
            panelTooth.hidden = false;
            document.getElementById('dentalToothName').textContent = t.name;
            const badge = document.getElementById('dentalToothCondition');
            badge.textContent = t.condition_label || window.t('Nothing recorded');
            badge.className = 'badge ' + (t.condition_label ? 'bg-primary' : 'bg-secondary');
            const f = document.getElementById('dentalFindingTooth');
            if (f) f.value = tooth;
            const link = document.getElementById('dentalPlanLink');
            if (link) link.href = root.dataset.planUrl + '?tooth=' + encodeURIComponent(tooth);

            const tr = document.getElementById('dentalTreatments');
            tr.replaceChildren();
            if (!t.treatments.length) tr.append(el('div', 'text-muted', window.t('No treatment planned or done on this tooth.')));
            t.treatments.forEach(x => {
                const row = el('div', 'dental-treat-item');
                const a = el('a', 'fw-semibold', x.description);
                a.href = root.dataset.planShowUrl.replace('__ID__', x.plan_id);
                row.append(a, document.createTextNode(' '), el('span', 'badge ' + x.badge, x.status));
                if (x.billed) row.append(document.createTextNode(' '), el('span', 'badge bg-light text-dark border', 'billed'));
                row.append(el('div', 'text-muted', [x.plan, x.date !== '—' ? x.date : null, x.doctor].filter(Boolean).join(' · ')));
                tr.append(row);
            });

            const hist = document.getElementById('dentalHistory');
            hist.replaceChildren();
            if (!t.history.length) hist.append(el('li', 'text-muted', window.t('No findings recorded yet.')));
            t.history.forEach(h => {
                const li = el('li', 'dental-hist-item' + (h.voided ? ' is-voided' : ''));
                const main = el('div', 'dental-hist-main');
                main.append(el('strong', null, h.condition), document.createTextNode((h.surfaces ? ' · ' + h.surfaces : '') + ' · ' + h.date));
                li.append(main);
                if (h.notes) li.append(el('div', 'text-muted', h.notes));
                if (h.by) li.append(el('div', 'text-muted', 'by ' + h.by));
                if (h.voided) li.append(el('div', 'text-danger', 'Voided: ' + (h.void_reason || '')));
                else if (document.getElementById('dentalVoidModal')) {
                    const b = el('button', 'btn btn-link btn-sm p-0 text-danger', window.t('Void this entry'));
                    b.type = 'button';
                    b.addEventListener('click', () => {
                        document.getElementById('dentalVoidForm').action = root.dataset.voidUrl.replace('__ID__', h.id);
                        document.getElementById('dentalVoidReason').value = '';
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('dentalVoidModal')).show();
                    });
                    li.append(b);
                }
                hist.append(li);
            });
        }

        function clear() {
            current = null;
            root.querySelectorAll('.dental-tooth').forEach(b => { b.classList.remove('is-selected'); b.setAttribute('aria-pressed', 'false'); });
            panelTooth.hidden = true;
            panelEmpty.hidden = false;
        }

        root.querySelectorAll('.dental-tooth').forEach(b => b.addEventListener('click', () => (current === b.dataset.tooth ? clear() : select(b.dataset.tooth))));
        root.querySelectorAll('[data-pick]').forEach(b => b.addEventListener('click', () => select(b.dataset.pick)));
        document.getElementById('dentalToothClose').addEventListener('click', clear);

        // After saving a finding the server returns here with ?tooth=NN, so the panel stays on that tooth.
        const wanted = new URLSearchParams(location.search).get('tooth');
        if (wanted && data[wanted]) select(wanted);

        // Open the tab named in the URL hash (#plans, #notes, #files)
        const tab = { '#plans': '#dental-plans', '#notes': '#dental-notes', '#files': '#dental-files' }[location.hash];
        const trigger = tab && document.querySelector('[data-bs-target="' + tab + '"]');
        if (trigger) bootstrap.Tab.getOrCreateInstance(trigger).show();
    }

    /* ───────── The tooth picker (plan form and procedure dialogs) ───────── */
    function initPicker() {
        const modalEl = document.getElementById('dentalPicker');
        if (!modalEl) return;
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const root = modalEl.querySelector('[data-dental-picker]');
        const list = document.getElementById('dentalPickerList');
        let selected = new Set();
        let target = null;   // the .dental-teeth-field being edited

        bindPrimaryToggle(document.getElementById('dentalPickerPrimary'), root);

        const paint = () => {
            root.querySelectorAll('.dental-tooth').forEach(b => {
                const on = selected.has(b.dataset.tooth);
                b.classList.toggle('is-selected', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            list.textContent = selected.size ? [...selected].sort().join(', ') : 'none';
        };

        root.querySelectorAll('.dental-tooth').forEach(b => b.addEventListener('click', () => {
            selected.has(b.dataset.tooth) ? selected.delete(b.dataset.tooth) : selected.add(b.dataset.tooth);
            paint();
        }));

        document.addEventListener('click', e => {
            const btn = e.target.closest('.dental-pick-teeth');
            if (!btn) return;
            target = btn.closest('.dental-teeth-field');
            selected = new Set([...target.querySelectorAll('.dental-teeth-chips input')].map(i => i.value));
            // show the primary teeth if the selection already includes some
            const sw = document.getElementById('dentalPickerPrimary');
            sw.checked = [...selected].some(t => Number(t[0]) >= 5);
            sw.dispatchEvent(new Event('change'));
            paint();
            // Opened from inside another dialog (edit / add procedure): step that one aside, then bring it back when done.
            const parentEl = btn.closest('.modal');
            if (parentEl) {
                const parent = bootstrap.Modal.getOrCreateInstance(parentEl);
                parentEl.addEventListener('hidden.bs.modal', () => {
                    modalEl.addEventListener('hidden.bs.modal', () => parent.show(), { once: true });
                    modal.show();
                }, { once: true });
                parent.hide();
            } else {
                modal.show();
            }
        });

        document.getElementById('dentalPickerClear').addEventListener('click', () => { selected.clear(); paint(); });
        document.getElementById('dentalPickerDone').addEventListener('click', () => {
            if (target) {
                const name = target.querySelector('.dental-pick-teeth').dataset.teethName;
                const chips = target.querySelector('.dental-teeth-chips');
                chips.replaceChildren();
                [...selected].sort().forEach(t => {
                    const b = el('span', 'badge bg-primary me-1', t);
                    const i = document.createElement('input');
                    i.type = 'hidden'; i.name = name; i.value = t;
                    b.append(i);
                    chips.append(b);
                });
            }
            modal.hide();
        });
    }

    /* ───────── The plan form: add / remove procedure rows, price from the service ───────── */
    function initPlanForm(form) {
        const rows = form.querySelector('#dentalRows');
        const tpl = document.getElementById('dentalRowTpl');
        if (rows && tpl) {
            let next = rows.querySelectorAll('.dental-row').length + 100;
            const renumber = () => {
                const all = rows.querySelectorAll('.dental-row');
                all.forEach((r, i) => {
                    r.querySelector('.dental-row-no').textContent = window.t('Procedure') + ' ' + (i + 1);
                    r.querySelector('.dental-row-remove').hidden = all.length === 1;
                });
            };
            document.getElementById('dentalAddRow').addEventListener('click', () => {
                const n = next++;
                const html = tpl.innerHTML.replace(/__i__/g, 'n' + n);
                const wrap = document.createElement('div');
                wrap.innerHTML = html.trim();
                rows.append(wrap.firstElementChild);
                renumber();
            });
            rows.addEventListener('click', e => {
                const rm = e.target.closest('.dental-row-remove');
                if (rm) { rm.closest('.dental-row').remove(); renumber(); }
            });
            renumber();
        }

        // Choosing a service fills its price and name (only while those are still empty / untouched).
        form.addEventListener('change', e => {
            if (!e.target.classList.contains('dental-service')) return;
            const opt = e.target.selectedOptions[0];
            const box = e.target.closest('.dental-item-fields');
            const price = box.querySelector('.dental-price');
            const desc = box.querySelector('.dental-desc');
            if (!opt || !opt.value) return;
            if (price && !price.readOnly && (price.value === '' || price.dataset.auto === '1')) { price.value = opt.dataset.price; price.dataset.auto = '1'; }
            if (desc && (desc.value === '' || desc.dataset.auto === '1')) { desc.value = opt.dataset.name; desc.dataset.auto = '1'; }
        });
        form.addEventListener('input', e => { if (e.target.dataset && e.target.dataset.auto) e.target.dataset.auto = '0'; });

        form.addEventListener('submit', e => {
            if (!form.checkValidity()) { e.preventDefault(); form.classList.add('was-validated'); form.querySelector(':invalid')?.focus(); }
        });
    }

    /* ───────── Billing panel: running total, enable the button ───────── */
    function initBill(form) {
        const boxes = () => [...form.querySelectorAll('input[name="items[]"]:not(:disabled)')];
        const total = form.querySelector('[data-bill-total]');
        const submit = form.querySelector('[data-bill-submit]');
        const all = form.querySelector('[data-bill-all]');
        const refresh = () => {
            const on = boxes().filter(b => b.checked);
            total.textContent = money(on.reduce((s, b) => s + Number(b.dataset.paise || 0), 0));
            submit.disabled = on.length === 0;
            if (all) all.checked = on.length > 0 && on.length === boxes().length;
        };
        form.addEventListener('change', refresh);
        if (all) all.addEventListener('change', () => { boxes().forEach(b => { b.checked = all.checked; }); refresh(); });
        refresh();
    }

    /* ───────── Status forms: the date and visit only matter when completing ───────── */
    function initStatusForm(form) {
        const sel = form.querySelector('select[name=status]');
        const extra = form.querySelector('.dental-done-fields');
        const sync = () => extra.classList.toggle('d-none', sel.value !== 'completed');
        sel.addEventListener('change', sync);
        sync();
    }

    /* ───────── Files: consent needs a signer, not necessarily a file ───────── */
    function initFileForm(form) {
        const kind = form.querySelector('#fileKind');
        const sync = () => {
            const consent = kind.value === 'consent';
            form.querySelector('#consentBy').classList.toggle('d-none', !consent);
            form.querySelector('#fileStar').classList.toggle('d-none', consent);
            form.querySelector('#fileInput').required = !consent;
        };
        kind.addEventListener('change', sync);
        sync();
        form.addEventListener('submit', e => {
            if (!form.checkValidity()) { e.preventDefault(); form.classList.add('was-validated'); form.querySelector(':invalid')?.focus(); }
        });
    }

    function boot() {
        const chart = document.querySelector('[data-dental-chart]');
        if (chart) initChart(chart);
        initPicker();
        document.querySelectorAll('[data-dental-form]').forEach(initPlanForm);
        document.querySelectorAll('[data-dental-bill]').forEach(initBill);
        document.querySelectorAll('.dental-status-form').forEach(initStatusForm);
        const files = document.getElementById('dentalFileForm');
        if (files) initFileForm(files);
        document.querySelectorAll('.dental-finding-form').forEach(f => f.addEventListener('submit', e => {
            if (!f.checkValidity()) { e.preventDefault(); f.classList.add('was-validated'); f.querySelector(':invalid')?.focus(); }
        }));
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
