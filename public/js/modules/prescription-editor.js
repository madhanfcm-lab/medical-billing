/* The prescription editor: add/remove medicine lines, search the catalogue, and show only the fields the chosen frequency needs. */
(function () {
    var form = document.querySelector('[data-rx-form]');
    if (!form) { return; }
    var list = form.querySelector('[data-rx-list]');
    var tpl = form.querySelector('[data-rx-template]');
    var searchUrl = form.dataset.searchUrl;
    var max = parseInt(form.dataset.max, 10) || 30;
    var timer;

    function rows() { return list.querySelectorAll('[data-rx-row]'); }

    function syncRow(row) {
        var freq = row.querySelector('[data-f=frequency_code]').value;
        row.querySelectorAll('[data-show-for]').forEach(function (el) {
            var wanted = el.dataset.showFor.split(' ');
            el.hidden = wanted.indexOf(freq) === -1;
        });
        var form_ = row.querySelector('[data-f=dosage_form]').value;
        var inj = row.querySelector('[data-inj-hint]');
        if (inj) { inj.hidden = form_ !== 'injection'; }
        var noDuration = freq === 'prn' || freq === 'stat';
        var hint = row.querySelector('[data-duration-hint]');
        if (hint) { hint.hidden = !noDuration; }
    }

    function renumber() {
        rows().forEach(function (row, i) {
            row.querySelector('[data-row-no]').textContent = i + 1;
            row.querySelectorAll('[name^="items["]').forEach(function (el) { el.name = el.name.replace(/^items\[[^\]]*\]/, 'items[' + i + ']'); });
        });
        var add = form.querySelector('[data-rx-add]');
        if (add) { add.disabled = rows().length >= max; }
    }

    function addRow() {
        if (rows().length >= max) { return null; }
        list.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__INDEX__/g, rows().length));
        var row = list.lastElementChild;
        syncRow(row); renumber();
        return row;
    }

    form.querySelector('[data-rx-add]').addEventListener('click', function () { var r = addRow(); if (r) { r.querySelector('[data-f=drug]').focus(); } });

    list.addEventListener('click', function (e) {
        var rm = e.target.closest('[data-rx-remove]');
        if (rm) {
            if (rows().length > 1) { rm.closest('[data-rx-row]').remove(); renumber(); }
            else { rm.closest('[data-rx-row]').querySelectorAll('input,select,textarea').forEach(function (el) { if (el.type !== 'hidden' || el.dataset.f === 'medicine_id') { el.value = ''; } }); syncRow(rm.closest('[data-rx-row]')); }
            return;
        }
        var pick = e.target.closest('[data-pick]');
        if (pick) { choose(pick.closest('[data-rx-row]'), JSON.parse(pick.dataset.pick)); }
    });

    list.addEventListener('change', function (e) { var row = e.target.closest('[data-rx-row]'); if (row) { syncRow(row); } });

    // Catalogue search: typing a name looks it up; picking a result fills in strength, form, route and unit. Typing and not picking keeps the free text.
    list.addEventListener('input', function (e) {
        if (!e.target.matches('[data-f=drug]')) { return; }
        var row = e.target.closest('[data-rx-row]');
        row.querySelector('[data-f=medicine_id]').value = '';   // typed text is no longer the picked medicine
        row.querySelector('[data-linked]').hidden = true;
        clearTimeout(timer);
        var q = e.target.value.trim(), box = row.querySelector('[data-results]');
        if (q.length < 2) { box.innerHTML = ''; return; }
        timer = setTimeout(function () {
            fetch(searchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (found) {
                    box.innerHTML = '';
                    found.forEach(function (m) {
                        var b = document.createElement('button'); b.type = 'button'; b.className = 'list-group-item list-group-item-action py-1 small';
                        b.dataset.pick = JSON.stringify(m); b.textContent = m.label + (m.generic ? ' · ' + m.generic : '');
                        box.appendChild(b);
                    });
                    if (!found.length) { var n = document.createElement('div'); n.className = 'list-group-item small text-muted py-1'; n.textContent = form.dataset.noMatch; box.appendChild(n); }
                }).catch(function () {});
        }, 200);
    });

    function choose(row, m) {
        row.querySelector('[data-f=medicine_id]').value = m.id;
        row.querySelector('[data-f=drug]').value = m.label;
        [['strength', m.strength], ['dosage_form', m.dosage_form], ['route', m.route], ['dose_unit', m.unit], ['quantity_unit', m.unit]].forEach(function (p) {
            var el = row.querySelector('[data-f=' + p[0] + ']'); if (el && p[1]) { el.value = p[1]; }
        });
        row.querySelector('[data-results]').innerHTML = '';
        row.querySelector('[data-linked]').hidden = false;
        syncRow(row);
        var next = row.querySelector('[data-f=dose_amount]'); if (next) { next.focus(); }
    }

    document.addEventListener('click', function (e) { if (!e.target.closest('[data-results]') && !e.target.matches('[data-f=drug]')) { list.querySelectorAll('[data-results]').forEach(function (b) { b.innerHTML = ''; }); } });

    rows().forEach(syncRow);
    renumber();
    if (!rows().length) { addRow(); }
})();
