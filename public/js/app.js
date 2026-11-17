// Dates in the clinic's own (browser) timezone: toISOString() is UTC, which is yesterday for the first hours of an Indian morning.
window.ymdLocal = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
window.todayYmd = () => ymdLocal(new Date());
/* Shared behaviour for every page. */
$.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-center', timeOut: 4000 };

/** SweetAlert2 confirmation. Resolves true when the user confirms. */
window.confirmAction = function ({ title = window.t('Are you sure?'), text = '', confirmText = window.t('Yes'), icon = 'warning' } = {}) {
    return Swal.fire({ title, text, icon, showCancelButton: true, confirmButtonText: confirmText,
        confirmButtonColor: '#0f8b8d', cancelButtonColor: '#6c757d', reverseButtons: true, focusCancel: true })
        .then(r => r.isConfirmed);
};

/** Client-side validation + double-submit protection for every <form data-loading-form>. */
$(document).on('submit', 'form[data-loading-form]', function (e) {
    const form = this;
    if (!form.checkValidity()) {
        e.preventDefault();
        e.stopPropagation();
        $(form).find(':invalid').addClass('is-invalid');
        form.querySelector(':invalid')?.focus();
        return;
    }
    // Optional confirmation (payments etc.): data-confirm-fn names a window function returning
    // {title, text, confirmText} or null when no confirmation is needed.
    if (form.dataset.confirmFn && !form.dataset.confirmed) {
        const cfg = window[form.dataset.confirmFn](form);
        if (cfg) {
            e.preventDefault();
            confirmAction(cfg).then(ok => { if (ok) { form.dataset.confirmed = '1'; form.requestSubmit(); } });
            return;
        }
    }
    const pressed = e.originalEvent && e.originalEvent.submitter;
    const $btn = pressed ? $(pressed) : $(form).find('button[type=submit], button:not([type])').filter(':visible').last();
    if ($btn.data('submitting')) { e.preventDefault(); return; }
    $btn.data('submitting', true).addClass('is-loading')
        .prepend('<span class="spinner-border spinner-border-sm me-2" role="status"></span>');
});

// Instant feedback: clear the red state as soon as a field becomes valid.
$(document).on('input change', '.is-invalid', function () {
    if (this.checkValidity()) $(this).removeClass('is-invalid');
});
$(document).on('blur', 'form[data-loading-form] .form-control, form[data-loading-form] .form-select', function () {
    $(this).toggleClass('is-invalid', !this.checkValidity());
});

/** Any <button class="js-action" data-url data-method data-title data-text>: confirm, then submit via the hidden form. */
$(document).on('click', '.js-action', function () {
    const $b = $(this);
    confirmAction({ title: $b.data('title'), text: $b.data('text'), confirmText: $b.data('confirm') || window.t('Yes, continue') }).then(ok => {
        if (!ok) return;
        $('#actionForm').attr('action', $b.data('url')).find('[name=_method]').val($b.data('method') || 'POST').end().trigger('submit');
    });
});

/* ---- patient search (top bar and every "pick a patient" field) ---- */
const esc = t => $('<i>').text(t == null ? '' : t).html();
const tone = id => 'avatar-tone-' + ((Number(id) || 0) % 6 + 1);
const initials = n => (n || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
const inrFmt = n => '₹' + Number(n).toLocaleString('en-IN', { maximumFractionDigits: 0 });

/** One result row: avatar, name, phone · ID · age, and a red "owes ₹x" pill when they have unpaid bills. */
window.patientResult = function (r) {
    if (r.loading) return r.text;
    if (!r.name) return r.text;
    return $(`<div class="pt-result"><span class="avatar ${tone(r.id)}">${esc(initials(r.name))}</span>
        <div><div class="pt-name">${esc(r.name)}</div><div class="pt-meta">${esc(r.phone)} · ${esc(r.uhid)}${r.meta ? ' · ' + esc(r.meta) : ''}</div></div>
        ${r.due > 0 ? `<span class="pt-due">owes ${inrFmt(r.due)}</span>` : ''}</div>`);
};
/** When nothing matches, offer to register the person using what was typed. */
window.patientNoResults = function (registerUrl) {
    return function (params) {
        // Select2 does not hand the typed text to this callback, so read it from the open search box
        const term = ($('.select2-container--open .select2-search__field').val() || '').trim();
        if (!registerUrl) return window.t('No patient found');
        return $(`<div class="pt-empty"><div class="text-muted mb-1">${window.t('No patient found for')} “${esc(term)}”.</div>
            <a href="${registerUrl}?q=${encodeURIComponent(term)}"><i class="bi bi-person-plus me-1"></i>${window.t('Register')} “${esc(term)}” ${window.t('as a new patient')}</a></div>`);
    };
};

/** Select2 bound to the patient search endpoint: <select class="js-patient-select" data-url="{{ route('patients.search') }}"> */
window.initPatientSelect = function (root) {
    $(root || document).find('.js-patient-select').each(function () {
        const $s = $(this);
        $s.select2({
            theme: 'bootstrap-5', width: '100%', placeholder: $s.data('placeholder') || window.t('Click to see patients, or type a name, phone or ID…'), dropdownParent: $s.closest('.modal').length ? $s.closest('.modal') : $(document.body),
            minimumInputLength: 0, allowClear: true, templateResult: window.patientResult,
            language: { noResults: window.patientNoResults($s.data('register-url')), searching: () => window.t('Looking…'), loadingMore: () => window.t('Loading more patients…') },
            ajax: { url: $s.data('url'), dataType: 'json', delay: 200, data: p => ({ q: p.term || '', page: p.page || 1 }), processResults: d => ({ results: d.results, pagination: d.pagination }) },
        });
    });
};
initPatientSelect();

// ---- Global patient search: the top-bar box opens a pop-up with the results, on every page ----
(function () {
    const $top = $('#globalSearchInput'), el = document.getElementById('globalSearchModal');
    if (!el) return;
    const $m = $(el), $in = $('#gsInput'), $res = $('#gsResults'), $status = $('#gsStatus'), $more = $('#gsMore');
    const cfg = { url: el.dataset.url, profile: el.dataset.profile, register: el.dataset.register, bill: el.dataset.bill, appt: el.dataset.canAppt === '1' };
    let page = 1, term = '', timer, token = 0;

    const row = r => {
        const prof = cfg.profile.replace('__ID__', r.id);
        const acts = [`<a class="btn btn-sm btn-outline-secondary" href="${prof}" data-gs-open><i class="bi bi-person-lines-fill me-1"></i>Profile</a>`];
        if (cfg.appt) acts.push(`<a class="btn btn-sm btn-outline-primary" href="#" data-book-appt data-gs-close data-patient-id="${r.id}" data-patient-label="${esc(r.name)} · ${esc(r.phone)} · ${esc(r.uhid)}"><i class="bi bi-calendar-plus me-1"></i>Book</a>`);
        if (cfg.bill) acts.push(`<a class="btn btn-sm btn-outline-success" href="${cfg.bill.replace('__ID__', r.id)}"><i class="bi bi-receipt me-1"></i>Bill</a>`);
        return `<div class="list-group-item gs-row" role="option" tabindex="-1" data-profile="${prof}">
            <a href="${prof}" class="gs-main text-decoration-none text-reset"><span class="avatar ${tone(r.id)}">${esc(initials(r.name))}</span>
            <div class="flex-grow-1"><div class="pt-name">${esc(r.name)}</div><div class="pt-meta">${esc(r.phone)} · ${esc(r.uhid)}${r.meta ? ' · ' + esc(r.meta) : ''}</div></div>
            ${r.due > 0 ? `<span class="pt-due">owes ${inrFmt(r.due)}</span>` : ''}</a>
            <div class="gs-acts">${acts.join('')}</div></div>`;
    };
    const load = (reset) => {
        const my = ++token; if (reset) { page = 1; $res.empty(); $more.addClass('d-none'); }
        $status.text(window.t('Looking…'));
        $.getJSON(cfg.url, { q: term, page }).done(d => {
            if (my !== token) return;
            $res.append(d.results.map(row).join(''));
            const none = !$res.children().length;
            $status.html(none ? (term ? `${window.t('No patient found for')} “${esc(term)}”.` : window.t('No patients yet.')) : '');
            $more.toggleClass('d-none', !(d.pagination && d.pagination.more));
            $('#gsRegister').html(cfg.register && term ? `<a href="${cfg.register}?q=${encodeURIComponent(term)}" data-modal-form><i class="bi bi-person-plus me-1"></i>${window.t('Register')} “${esc(term)}” ${window.t('as a new patient')}</a>` : (cfg.register ? `<a href="${cfg.register}" data-modal-form><i class="bi bi-person-plus me-1"></i>Register a new patient</a>` : ''));
        }).fail(() => { if (my === token) $status.text(window.t('Could not search. Please try again.')); });
    };
    const open = (seed) => {
        if (typeof seed === 'string') $in.val(seed);
        bootstrap.Modal.getOrCreateInstance(el).show();
    };
    window.openGlobalSearch = open;

    $m.on('shown.bs.modal', () => { $in.trigger('focus').select(); term = $in.val().trim(); load(true); });
    $m.on('hidden.bs.modal', () => { $top.val(''); });
    $in.on('input', () => { clearTimeout(timer); timer = setTimeout(() => { term = $in.val().trim(); load(true); }, 200); });
    $more.on('click', 'button', () => { page++; load(false); });
    $('.modal-body', el).on('scroll', function () { if (!$more.hasClass('d-none') && this.scrollTop + this.clientHeight >= this.scrollHeight - 40) { $more.addClass('d-none'); page++; load(false); } });
    $m.on('click', '[data-gs-open]', () => {});
    $m.on('click', '[data-gs-close]', () => bootstrap.Modal.getOrCreateInstance(el).hide());

    // keyboard: arrows move through the results, Enter opens the chosen patient
    $in.on('keydown', e => {
        const rows = $res.find('.gs-row'); if (!rows.length) return;
        const cur = rows.filter('.is-active'); let i = rows.index(cur);
        if (e.key === 'ArrowDown') { e.preventDefault(); i = Math.min(rows.length - 1, i + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); i = Math.max(0, i - 1); }
        else if (e.key === 'Enter') { e.preventDefault(); window.location = (cur.length ? cur : rows.first()).data('profile'); return; }
        else return;
        rows.removeClass('is-active'); const r = rows.eq(i).addClass('is-active'); r[0].scrollIntoView({ block: 'nearest' });
    });

    // the top-bar box: a click, or the first key typed, opens the pop-up
    $top.on('focus click', () => open($top.val()));
    $top.on('keydown', e => { if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); open(e.key); } });
    $(document).on('keydown', e => {
        if (e.key === '/' && !e.ctrlKey && !e.metaKey && !/^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) && !e.target.isContentEditable) { e.preventDefault(); open(''); }
    });
})();

// ---- Book appointment pop-up (follow-ups, patient page, enquiries, + New): stay on the page you are on ----
(function () {
    const el = document.getElementById('bookApptModal'); if (!el) return;
    const $m = $(el), $f = $('#bookApptForm'), $sel = $('#ba_patient');
    const today = () => todayYmd();
    const clearErrors = () => { $f.find('[data-err]').text(''); $('#baError').addClass('d-none').text(''); $f.find('.is-invalid').removeClass('is-invalid'); };

    window.openBookAppointment = function (o) {
        o = o || {}; clearErrors();
        $f[0].reset();
        $('#baOverlap').addClass('d-none'); $('#ba_overlap').prop('checked', false);
        $('#ba_follow_up').val(o.followUp || ''); $('#ba_enquiry').val(o.enquiry || o.enquiryId || '');
        setNewPatient(false);
        $('#baNote').toggleClass('d-none', !o.note).find('.alert').text(o.note || '');
        // a known patient is fixed; otherwise pick one (the list opens with everybody)
        $sel.empty();
        if (o.patientId) {
            $sel.append(new Option(o.patientLabel || 'Patient', o.patientId, true, true)).trigger('change').prop('disabled', true).removeAttr('name');
            $('#ba_patient_fixed').val(o.patientId).prop('disabled', false);
        } else {
            $sel.prop('disabled', false).attr('name', 'patient_id').val(null).trigger('change');
            $('#ba_patient_fixed').prop('disabled', true).val('');
        }
        $('#ba_doctor').val(o.doctorId || '');
        $('#ba_date').val(o.date || today()); $('#ba_time').val(o.time || ''); $('#ba_dur').val(o.duration || 15); $('#ba_type').val(o.type || ''); $('#ba_reason').val(o.reason || '');
        loadSlots();
        bootstrap.Modal.getOrCreateInstance(el).show();
    };

    // a patient who is not registered yet can be added in the same step
    function setNewPatient(on) {
        $('#baPatientBox').toggleClass('d-none', on); $('#baNewPatient').toggleClass('d-none', !on);
        $('#baNewPatient').find('input,select').prop('disabled', !on);
        if (on) { $sel.prop('disabled', true).removeAttr('name'); $('#ba_patient_fixed').prop('disabled', true); $('#ba_np_name').trigger('focus'); }
        else if (!$('#ba_patient_fixed').val()) { $sel.prop('disabled', false).attr('name', 'patient_id'); }
    }
    $(document).on('click', '#baNewPatientToggle', e => { e.preventDefault(); setNewPatient(true); });
    $(document).on('click', '#baNewPatientBack', e => { e.preventDefault(); setNewPatient(false); });

    // the doctor's free times on that day, as buttons (only when the doctor has working hours set up)
    let slotReq = 0;
    function loadSlots() {
        const doctor = $('#ba_doctor').val(), date = $('#ba_date').val(), box = $('#baSlotsBox');
        if (!doctor || !date) { box.addClass('d-none'); return; }
        const my = ++slotReq;
        fetch($f.data('slotsUrl') + '?' + new URLSearchParams({ doctor_id: doctor, date: date, duration: $('#ba_dur').val() || 15 }), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.ok ? r.json() : Promise.reject())
            .then(d => {
                if (my !== slotReq) return;
                if (!d.restricted) { box.addClass('d-none'); return; }   // no working hours set: any time is allowed
                box.removeClass('d-none');
                $('#baSlotsHint').text(d.slots.length ? window.t('Free times for this doctor') + ' (' + d.minutes + ' ' + window.t('min') + '):' : window.t('The doctor has no free time on this day. Pick another day.'));
                $('#baSlots').html(d.slots.map(s => '<button type="button" class="btn btn-sm btn-outline-primary js-ba-slot' + (s === $('#ba_time').val() ? ' active' : '') + '" data-time="' + s + '">' + s + '</button>').join(''));
            })
            .catch(() => box.addClass('d-none'));
    }
    $(document).on('click', '.js-ba-slot', function () { $('#ba_time').val($(this).data('time')); $('#baSlots .js-ba-slot').removeClass('active'); $(this).addClass('active'); });
    $('#ba_doctor, #ba_date, #ba_dur').on('change', loadSlots);

    // any link or button marked data-book-appt opens the pop-up instead of leaving the page (the link still works without JavaScript)
    $(document).on('click', '[data-book-appt]', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.which === 2) return;
        e.preventDefault();
        const d = $(this).data(), open = () => window.openBookAppointment({ patientId: d.patientId, patientLabel: d.patientLabel, doctorId: d.doctorId, reason: d.reason, date: d.date, time: d.time, followUp: d.followUp, enquiry: d.enquiry, note: d.note });
        // from the search pop-up: let it close first
        const gs = document.getElementById('globalSearchModal');
        if (gs && gs.classList.contains('show')) { $(gs).one('hidden.bs.modal', open); bootstrap.Modal.getOrCreateInstance(gs).hide(); } else open();
    });
    // enquiries create the patient first, then the pop-up opens with what they asked for
    $(document).on('submit', 'form[data-book-enquiry]', function (e) {
        e.preventDefault();
        const form = this, btn = $(form).find('button').prop('disabled', true);
        fetch(form.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content'), 'Accept': 'application/json' }, body: new FormData(form) })
            .then(r => r.ok ? r.json() : Promise.reject()).then(d => window.openBookAppointment(d)).catch(() => form.submit()).finally(() => btn.prop('disabled', false));
    });

    $f.on('submit', function (e) {
        e.preventDefault(); clearErrors();
        const $b = $('#baSubmit').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Booking…');
        fetch(this.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content'), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(this) })
            .then(async r => ({ status: r.status, data: await r.json().catch(() => ({})) }))
            .then(({ status, data }) => {
                if (status === 422 && data.errors) {
                    Object.entries(data.errors).forEach(([k, v]) => {
                        const slot = $f.find('[data-err="' + k + '"]'); if (slot.length) slot.text(v[0]); else $('#baError').removeClass('d-none').text(v[0]);
                        if (k === 'appointment_time' && /already has/i.test(v[0])) $('#baOverlap').removeClass('d-none');
                        if (k.indexOf('.') > -1 && !slot.length) $('#baError').removeClass('d-none').text(v[0]);
                    });
                    return;
                }
                if (status >= 400 || !data.success) { $('#baError').removeClass('d-none').text(data.message || window.t('Something went wrong. Please try again.')); return; }
                bootstrap.Modal.getOrCreateInstance(el).hide();
                // a page can take over (the calendar redraws itself); otherwise refresh, and the message shows after it
                if (typeof window.onAppointmentBooked === 'function') window.onAppointmentBooked(data, { enquiry: $('#ba_enquiry').val() });
                else window.location.reload();
            })
            .catch(() => $('#baError').removeClass('d-none').text(window.t('Could not reach the server. Please try again.')))
            .finally(() => $b.prop('disabled', false).html('<i class="bi bi-calendar-check me-1"></i>Book appointment'));
    });
})();

// ---- Set follow-up pop-up: same idea, from the patient page, a visit, an EMI plan, the + New menu or the list ----
(function () {
    const el = document.getElementById('followUpModal'); if (!el) return;
    const $f = $('#followUpForm'), $sel = $('#fu_patient');
    const clear = () => { $f.find('[data-err]').text(''); $('#fuError').addClass('d-none').text(''); };
    const weekOn = () => { const d = new Date(); d.setDate(d.getDate() + 7); return ymdLocal(d); };

    window.openFollowUp = function (o) {
        o = o || {}; clear(); $f[0].reset();
        $('#fu_visit').val(o.visit || ''); $('#fu_plan').val(o.emiPlan || '');
        $sel.empty();
        if (o.patientId) {
            $sel.append(new Option(o.patientLabel || 'Patient', o.patientId, true, true)).trigger('change').prop('disabled', true).removeAttr('name');
            $('#fu_patient_fixed').val(o.patientId).prop('disabled', false);
        } else {
            $sel.prop('disabled', false).attr('name', 'patient_id').val(null).trigger('change');
            $('#fu_patient_fixed').prop('disabled', true).val('');
        }
        $('#fu_doctor').val(o.doctorId || '');
        $('#fu_date').val(o.date || weekOn()); $('#fu_time').val(''); $('#fu_reason').val(o.reason || '');
        bootstrap.Modal.getOrCreateInstance(el).show();
    };

    $(document).on('click', '[data-followup-new]', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.which === 2) return;
        e.preventDefault();
        const d = $(this).data();
        window.openFollowUp({ patientId: d.patientId, patientLabel: d.patientLabel, doctorId: d.doctorId, reason: d.reason, visit: d.visit, emiPlan: d.emiPlan });
    });

    $f.on('submit', function (e) {
        e.preventDefault(); clear();
        const $b = $('#fuSubmit').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Saving…');
        fetch(this.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content'), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(this) })
            .then(async r => ({ status: r.status, data: await r.json().catch(() => ({})) }))
            .then(({ status, data }) => {
                if (status === 422 && data.errors) {
                    Object.entries(data.errors).forEach(([k, v]) => { const slot = $f.find('[data-err="' + k + '"]'); if (slot.length) slot.text(v[0]); else $('#fuError').removeClass('d-none').text(v[0]); });
                    return;
                }
                if (status >= 400 || !data.success) { $('#fuError').removeClass('d-none').text(data.message || window.t('Something went wrong. Please try again.')); return; }
                bootstrap.Modal.getOrCreateInstance(el).hide();
                window.location.reload();
            })
            .catch(() => $('#fuError').removeClass('d-none').text(window.t('Could not reach the server. Please try again.')))
            .finally(() => $b.prop('disabled', false).html('<i class="bi bi-calendar-check me-1"></i>Schedule follow-up'));
    });
})();

// ---- Long create forms (new visit, EMI plan, enquiry) open in a pop-up: the page's own form is fetched and shown in place ----
(function () {
    const el = document.getElementById('remoteModal'); if (!el) return;
    const $m = $(el), $body = $('#remoteBody'), $title = $('#remoteTitle');
    const csrf = () => $('meta[name=csrf-token]').attr('content');
    const unload = $f => $f.find('button').filter(':visible').each(function () { $(this).data('submitting', false).removeClass('is-loading').prop('disabled', false).find('.spinner-border').remove(); });

    $(document).on('click', 'a[data-modal-form]', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.which === 2) return;
        e.preventDefault();
        const url = this.href + (this.href.includes('?') ? '&' : '?') + 'modal=1';
        const gs = document.getElementById('globalSearchModal'); if (gs && gs.classList.contains('show')) bootstrap.Modal.getOrCreateInstance(gs).hide();
        $title.text(''); $body.html('<div class="text-center text-muted p-5"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>');
        bootstrap.Modal.getOrCreateInstance(el).show();
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.ok ? r.text() : Promise.reject())
            .then(html => {
                $body.html(html);   // inline scripts of the form run here
                $title.text($body.find('[data-modal-title]').first().data('modalTitle') || '');
                $body.find('.card-footer a.btn-light').attr('data-bs-dismiss', 'modal').attr('href', '#');
                window.initPatientSelect($body); window.initDatePickers($body[0]); window.initTimePickers($body[0]);
                $body.find('input:visible:not([disabled]),select:visible:not([disabled])').first().trigger('focus');
            })
            .catch(() => { window.location = this.href; });
    });
    $m.on('hidden.bs.modal', () => $body.empty());

    // runs before the shared form check: it only takes over once the form is valid and confirmed
    $m.on('submit', 'form', function (e) {
        const form = this;
        if (!form.checkValidity()) return;
        if (form.dataset.confirmFn && !form.dataset.confirmed) return;
        e.preventDefault();
        const $f = $(form); $f.find('.alert-modal').remove(); $f.find('.is-invalid').removeClass('is-invalid');
        const fail = msg => $f.find('.card-body').first().prepend('<div class="col-12 alert alert-danger alert-modal py-2 mb-0">' + esc(msg) + '</div>');
        fetch(form.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form, e.originalEvent && e.originalEvent.submitter || undefined) })
            .then(async r => ({ status: r.status, data: await r.json().catch(() => ({})) }))
            .then(({ status, data }) => {
                delete form.dataset.confirmed; unload($f);
                if (status === 422 && data.errors) {
                    let first = null;
                    Object.entries(data.errors).forEach(([k, v]) => {
                        const $i = $f.find('[name="' + k + '"]').not('[type=hidden]').first();
                        if ($i.length) { $i.addClass('is-invalid'); let $fb = $i.closest('.col-md-3,.col-md-4,.col-md-5,.col-md-6,.col-md-7,.col-12,div').find('.invalid-feedback').first(); if (!$fb.length) $fb = $('<div class="invalid-feedback">').insertAfter($i.next('.select2').length ? $i.next('.select2') : $i); $fb.addClass('d-block').text(v[0]); first = first || $i; }
                        else fail(v[0]);
                    });
                    if (first) first[0].scrollIntoView({ block: 'center' });
                    return;
                }
                if (status >= 400 || !data.success) return fail(data.message || window.t('Something went wrong. Please try again.'));
                window.location = data.url;
            })
            .catch(() => { delete form.dataset.confirmed; unload($f); fail(window.t('Could not reach the server. Please try again.')); });
    });
})();

// A click on a menu item remembers "the mouse is on the menu" for the next page; moving away closes it again.
$('#sidebar').on('click', 'a.nav-item-link', function (e) {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.which === 2) return;
    try { sessionStorage.setItem('sidebarKeepOpen', String(Date.now())); } catch (err) {}
});
(function () {
    const root = document.documentElement;
    if (!root.classList.contains('sidebar-keepopen')) return;
    const close = () => { root.classList.remove('sidebar-keepopen'); document.removeEventListener('mousemove', onMove); document.removeEventListener('touchstart', close); };
    const onMove = e => { if (!e.target.closest || !e.target.closest('#sidebar')) close(); };
    document.addEventListener('mousemove', onMove);
    document.addEventListener('touchstart', close, { passive: true });
    setTimeout(close, 6000);          // never stay open on its own for long (e.g. the mouse was not actually there)
})();

// Sidebar: a slim rail that opens on hover. "Pin" keeps it open (remembered on this computer).
(function () {
    const $pin = $('#sidebarPin');
    const paint = () => {
        const on = document.documentElement.classList.contains('sidebar-pinned');
        $pin.find('i').attr('class', 'bi ' + (on ? 'bi-pin-angle-fill' : 'bi-pin-angle'));
        $pin.find('span').text(on ? window.t('Unpin menu') : window.t('Pin menu open'));
        $pin.attr('title', on ? window.t('Let the menu hide again') : window.t('Keep the menu open'));
    };
    $pin.on('click', function () {
        const on = document.documentElement.classList.toggle('sidebar-pinned');
        try { localStorage.setItem('sidebarPinned', on ? '1' : '0'); } catch (e) {}
        paint();
    });
    paint();
})();

$('#sidebarToggle, #sidebarBackdrop').on('click', function () {
    $('#sidebar').toggleClass('open');
    $('#sidebarBackdrop').toggleClass('show');
});


/* ---- date pickers ----
 * Every <input type="date"> becomes an interactive visual calendar pop-up (no manual typing).
 * Clicking anywhere on the field opens the calendar directly, and picking a date immediately updates filters. */
(function () {
    // Native fallback for any unprocessed date input: clicking anywhere triggers native visual picker
    $(document).on('click', 'input[type="date"]', function () {
        if (!this._flatpickr && typeof this.showPicker === 'function') {
            try { this.showPicker(); } catch (e) {}
        }
    });

    if (!window.flatpickr) return;

    // Setting a date from code ($('#fFrom').val('2026-01-01') or $('#fFrom').val('')) updates or clears the calendar
    const nativeVal = $.fn.val;
    $.fn.val = function (value) {
        const result = nativeVal.apply(this, arguments);
        if (arguments.length && value !== undefined) {
            this.each(function () {
                if (this._flatpickr) {
                    const v = nativeVal.call($(this));
                    if (!v) {
                        this._flatpickr.clear();
                    } else {
                        this._flatpickr.setDate(v, false);
                    }
                }
            });
        }
        return result;
    };

    window.initDatePickers = function (root) {
        $(root || document).find('input[type=date]').each(function () {
            if (this._flatpickr) return;
            const el = this, required = el.required;
            flatpickr(el, {
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd-m-Y',
                allowInput: false, // Disallow manual typing - users select visually from calendar
                clickOpens: true,
                monthSelectorType: 'dropdown',
                altInputClass: el.className + ' js-flatpickr-alt',
                minDate: el.getAttribute('min') || null,
                maxDate: el.getAttribute('max') || null,
                defaultDate: el.value || null,
                onChange(selectedDates, dateStr, fp) {
                    // Instantly trigger change so DataTables and filter bars reload without extra clicks
                    $(el).trigger('change');
                },
                onReady(selected, str, fp) {
                    fp.altInput.placeholder = el.placeholder || (el.id === 'fFrom' ? window.t('From date') : (el.id === 'fTo' ? window.t('To date') : window.t('Select date')));
                    fp.altInput.autocomplete = 'off';
                    fp.altInput.setAttribute('readonly', 'readonly');
                    fp.altInput.style.cursor = 'pointer';

                    // Clicking or focusing on the visual input immediately opens the calendar
                    $(fp.altInput).on('click focus', function () {
                        fp.open();
                    });

                    const foot = $('<div class="fp-foot"><button type="button" class="fp-today"><i class="bi bi-calendar-check me-1"></i>Today</button>' + (required ? '' : '<button type="button" class="fp-clear"><i class="bi bi-x-circle me-1"></i>Clear</button>') + '</div>');
                    foot.on('click', '.fp-today', () => {
                        const t = new Date();
                        if ((!fp.config.maxDate || t <= fp.config.maxDate) && (!fp.config.minDate || t >= fp.config.minDate)) {
                            fp.setDate(t, true);
                        }
                        fp.close();
                    });
                    foot.on('click', '.fp-clear', () => {
                        fp.clear();
                        $(el).trigger('change');
                        fp.close();
                    });
                    $(fp.calendarContainer).append(foot);
                },
            });
        });
    };

    /* Time fields: pick the time from a clock with up/down arrows (12-hour with AM/PM), never type it. The form still gets HH:MM. */
    window.initTimePickers = function (root) {
        $(root || document).find('input[type=time]').each(function () {
            if (this._flatpickr) return;
            const el = this, required = el.required;
            flatpickr(el, {
                enableTime: true, noCalendar: true, dateFormat: 'H:i', altInput: true, altFormat: 'h:i K', time_24hr: false, minuteIncrement: 5,
                allowInput: false, clickOpens: true, defaultDate: el.value || null, altInputClass: el.className + ' js-flatpickr-alt',
                onChange() { $(el).trigger('change'); },
                onReady(selected, str, fp) {
                    fp.altInput.placeholder = el.placeholder || window.t('Select time');
                    fp.altInput.autocomplete = 'off';
                    fp.altInput.setAttribute('readonly', 'readonly');
                    fp.altInput.style.cursor = 'pointer';
                    $(fp.altInput).on('click focus', () => fp.open());
                    const foot = $('<div class="fp-foot"><button type="button" class="fp-now"><i class="bi bi-clock me-1"></i>Now</button>' + (required ? '' : '<button type="button" class="fp-clear"><i class="bi bi-x-circle me-1"></i>Clear</button>') + '</div>');
                    foot.on('click', '.fp-now', () => { fp.setDate(new Date(), true); fp.close(); });
                    foot.on('click', '.fp-clear', () => { fp.clear(); $(el).trigger('change'); fp.close(); });
                    $(fp.calendarContainer).append(foot);
                },
            });
        });
    };

    // Initialize on document ready and whenever dynamic modal/content opens
    $(function () {
        window.initDatePickers();
        window.initTimePickers();
        $(document).on('shown.bs.modal shown.bs.collapse', function (e) {
            window.initDatePickers(e.target);
            window.initTimePickers(e.target);
        });
    });
})();

/* ---- picture pickers (Settings, Doctors, Branches, Website): show a chosen picture straight away, before saving ---- */
$(document).on('change', '.js-img-input', function () {
    const f = this.files && this.files[0];
    if (!f) return;
    const $box = $(this).closest('.img-field');
    $box.find('.js-img-preview').attr('src', URL.createObjectURL(f)).removeClass('d-none');
    $box.find('.js-img-placeholder').addClass('d-none');
    $box.find('.js-img-remove').prop('checked', false);
});
