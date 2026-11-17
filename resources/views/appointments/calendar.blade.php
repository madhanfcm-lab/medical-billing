@extends('layouts.app')
@section('title', __('Appointment calendar'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('appointments.index') }}">{{ __('Appointments') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Calendar') }}</li>
@endsection
@section('actions')
    <a href="{{ route('appointments.index') }}" class="btn btn-outline-secondary"><i class="bi bi-list-ul me-1"></i>{{ __('List view') }}</a>
    @if ($canManage)<a href="{{ route('appointments.create') }}" class="btn btn-primary" data-book-appt><i class="bi bi-plus-lg me-1"></i>{{ __('Book appointment') }}</a>@endif
@endsection

@section('content')
<div class="row g-3 appt-cal">
    <div class="col-xl-9">
        <div class="card mb-3"><div class="card-body row g-2 align-items-end">
            @if ($doctors->isNotEmpty())
            <div class="col-6 col-md-3"><label class="form-label small mb-1" for="f_doctor">{{ __('Doctor') }}</label>
                <select id="f_doctor" class="form-select form-select-sm"><option value="">{{ __('All doctors') }}</option>@foreach ($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
            @endif
            @if ($branches->count() > 1)
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="f_branch">{{ __('Branch') }}</label>
                <select id="f_branch" class="form-select form-select-sm"><option value="">{{ __('All branches') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
            @endif
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="f_status">{{ __('Status') }}</label>
                <select id="f_status" class="form-select form-select-sm"><option value="">{{ __('Any status') }}</option>@foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="f_type">{{ __('Type') }}</label>
                <select id="f_type" class="form-select form-select-sm"><option value="">{{ __('Any type') }}</option>@foreach ($types as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="f_date">{{ __('Go to date') }}</label><input type="date" id="f_date" class="form-control form-control-sm"></div>
            <div class="col-auto"><button type="button" class="btn btn-sm btn-light" id="f_reset">{{ __('Reset') }}</button></div>
            @if ($branchName)<div class="col-12 small text-muted"><i class="bi bi-building me-1"></i>{{ __('Showing') }} <strong>{{ $branchName }}</strong>{{ __('. Use the branch switcher in the top bar to look at another branch.') }}</div>@endif
            <div class="col-12 small text-muted d-none" id="shadingNote"><i class="bi bi-info-circle me-1"></i><span></span></div>
        </div></div>

        <div class="card"><div class="card-body p-2 p-md-3 position-relative">
            <div id="calLoading" class="cal-loading d-none"><span class="spinner-border spinner-border-sm me-2"></span>{{ __('Loading…') }}</div>
            <div id="calendar"></div>
        </div></div>
    </div>

    <div class="col-xl-3">
        <div class="card mb-3"><div class="card-header">{{ __('Colours') }}</div><div class="card-body small">
            <div class="d-flex flex-wrap gap-2 mb-2">@foreach ($statuses as $s)<span class="d-inline-flex align-items-center gap-1"><i class="legend-dot" style="background:{{ $s->color() }}"></i>{{ $s->label() }}</span>@endforeach</div>
            <div class="text-muted">{{ __('Shaded areas (pick a doctor):') }} <span class="legend-shade off"></span> {{ __('off hours ·') }} <span class="legend-shade brk"></span> {{ __('break ·') }} <span class="legend-shade lv"></span> {{ __('leave') }}</div>
            @if ($canManage)<div class="text-muted mt-2">{{ __('Click an empty time to book. Drag an appointment to move it.') }}</div>@endif
        </div></div>

        @can('enquiries.view')
        <div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Booking requests') }}</span><span class="badge {{ $requestCount > 0 ? 'bg-warning text-dark' : 'bg-secondary' }}">{{ $requestCount }}</span></div>
            <div class="list-group list-group-flush">
                @forelse ($requests as $e)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between gap-2">
                            <div class="min-w-0"><a href="{{ route('enquiries.show', $e) }}" class="fw-semibold">{{ $e->name }}</a>
                                <div class="small text-muted">{{ $e->treatment ?: 'General enquiry' }}</div>
                                <div class="small text-muted"><i class="bi bi-telephone"></i> {{ $e->phone }}@if ($e->preferred_date) {{ __('· wants :v1', ['v1' => format_date($e->preferred_date)]) }}@endif @if ($e->time_slot) · {{ \Illuminate\Support\Str::before($e->time_slot, ' (') }}@endif</div>
                                <div class="small text-muted">{{ $e->source_label }}@if ($e->branch) · {{ $e->branch->name }}@endif · {{ $e->created_at->diffForHumans() }}</div></div>
                            @can('enquiries.manage')
                                <form method="POST" action="{{ route('enquiries.book', $e) }}" class="flex-shrink-0" data-book-enquiry>@csrf<button class="btn btn-sm btn-primary" title="{{ __('Book an appointment for this request') }}"><i class="bi bi-calendar-plus me-1"></i>{{ __('Book') }}</button></form>
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="list-group-item text-muted small">{{ __('No requests waiting. New website enquiries and walk-ins appear here.') }}</div>
                @endforelse
                @if ($requestCount > $requests->count())<a href="{{ route('enquiries.index') }}" class="list-group-item list-group-item-action small text-center">{{ __('See all :v1 requests', ['v1' => $requestCount]) }}</a>@endif
            </div>
        </div>
        @endcan
    </div>
</div>

<div class="modal fade" id="apptDetail" tabindex="-1" aria-labelledby="dtTitle" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><div><h5 class="modal-title" id="dtTitle">{{ __('Appointment') }}</h5><div class="small text-muted" id="dtNumber"></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body"><span class="badge mb-2" id="dtBadge"></span><div id="dtBody"></div></div>
    <div class="modal-footer flex-wrap justify-content-start gap-1" id="dtActions"></div>
</div></div></div>

@include('appointments._modals')
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
<script>
(function () {
    const URLS = {
        events: @json(route('appointments.calendar.events')),
        availability: @json(route('appointments.calendar.availability')),
        reschedule: @json(route('appointments.reschedule', ['appointment' => '__ID__'])),
    };
    const CAN_MANAGE = @json($canManage);
    const DURATIONS = @json(\App\Http\Requests\Appointments\StoreAppointmentRequest::DURATIONS);
    const KEY = 'clinic_appointment_calendar';

    // The clinic's own clock. Times are kept exactly as stored (no time zone conversion): the calendar runs in "UTC" mode purely so that
    // a time such as 10:30 is shown, and sent back, as 10:30 whatever time zone this browser is in.
    const serverNow = @json($serverNow), loadedAt = Date.now(), serverMs = new Date(serverNow + 'Z').getTime();
    const nowMs = () => serverMs + (Date.now() - loadedAt);
    const p2 = n => String(n).padStart(2, '0');
    const u2ymd = d => d.getUTCFullYear() + '-' + p2(d.getUTCMonth() + 1) + '-' + p2(d.getUTCDate());
    const u2hm = d => p2(d.getUTCHours()) + ':' + p2(d.getUTCMinutes());
    const csrf = () => $('meta[name=csrf-token]').attr('content');

    let saved = {}; try { saved = JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) {}
    ['doctor', 'branch', 'status', 'type'].forEach(k => { const $s = $('#f_' + k); if ($s.length && saved[k] && $s.find('option[value="' + saved[k] + '"]').length) $s.val(saved[k]); });

    const filters = () => {
        const o = {};
        [['doctor', 'doctor_id'], ['branch', 'branch_id'], ['status', 'status'], ['type', 'type']].forEach(([id, key]) => { const v = $('#f_' + id).val(); if (v) o[key] = v; });
        return o;
    };
    const getJson = (url, params) => fetch(url + '?' + new URLSearchParams(params), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.ok ? r.json() : Promise.reject(r));

    let slotMinutes = 15, loading = 0;
    const busy = d => { loading += d; $('#calLoading').toggleClass('d-none', loading <= 0); };
    const narrow = () => window.innerWidth < 768;
    const toolbars = () => narrow()
        ? { headerToolbar: { left: 'prev,next', center: 'title', right: 'today' }, footerToolbar: { center: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek' } }
        : { headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek' }, footerToolbar: false };

    const calendar = new FullCalendar.Calendar(document.getElementById('calendar'), Object.assign({
        timeZone: 'UTC', now: serverNow, nowIndicator: true,
        initialView: saved.view || (narrow() ? 'timeGridDay' : 'timeGridWeek'), initialDate: saved.date || undefined,
        locale: (window.I18N && I18N.fullcalendar) || 'en',
        buttonText: { today: window.t('Today'), month: window.t('Month'), week: window.t('Week'), day: window.t('Day'), list: window.t('Agenda') },
        firstDay: 1, height: 'auto', allDaySlot: false, expandRows: true, dayMaxEvents: 4, navLinks: true, weekNumbers: false,
        slotMinTime: '07:00:00', slotMaxTime: '22:00:00', slotDuration: '00:15:00', snapDuration: '00:05:00', slotLabelInterval: '01:00',
        scrollTime: p2(Math.max(7, new Date(serverNow + 'Z').getUTCHours() - 1)) + ':00:00',
        slotLabelFormat: { hour: 'numeric', minute: '2-digit', hour12: true }, eventTimeFormat: { hour: 'numeric', minute: '2-digit', hour12: true },
        noEventsContent: window.t('No appointments in this period.'),
        selectable: CAN_MANAGE, selectMirror: true, unselectAuto: true,
        editable: CAN_MANAGE, eventDurationEditable: false, eventStartEditable: CAN_MANAGE,

        // appointments
        events: (info, ok, fail) => { busy(1); getJson(URLS.events, Object.assign({ start: info.startStr, end: info.endStr }, filters())).then(ok).catch(() => { fail(); toastr.error(window.t('Could not load appointments.')); }).finally(() => busy(-1)); },
        // working hours, breaks and leave of the chosen doctor
        eventSources: [{
            id: 'shade', events: (info, ok, fail) => {
                const doctor = $('#f_doctor').val();
                if (!doctor) { $('#shadingNote').addClass('d-none'); ok([]); return; }
                getJson(URLS.availability, Object.assign({ start: info.startStr, end: info.endStr }, filters())).then(d => {
                    slotMinutes = DURATIONS.includes(d.slotMinutes) ? d.slotMinutes : 15;
                    $('#shadingNote').toggleClass('d-none', false).find('span').text(d.restricted ? window.t('Shaded times are outside this doctor’s working hours, in a break or on leave; they can not be booked.') : window.t('This doctor has no working hours set up yet, so any time can be booked.'));
                    ok(d.events);
                }).catch(() => fail());
            }
        }],

        eventContent: arg => {
            const t = arg.view.type; if (t === 'dayGridMonth' || t.startsWith('list') || arg.event.display === 'background') return true;   // true = FullCalendar's own rendering
            const p = arg.event.extendedProps, showDoctor = !$('#f_doctor').val();
            // a 15-minute slot is only one row tall: keep it to one line
            if (arg.event.end && (arg.event.end - arg.event.start) <= 15 * 60000) return { html: '<div class="fc-ev fc-ev-compact"><span class="fc-ev-n">' + esc(arg.event.title) + '</span><span class="fc-ev-t">' + u2hm(arg.event.start) + '</span></div>' };
            return { html: '<div class="fc-ev"><div class="fc-ev-t">' + esc(arg.timeText) + '</div><div class="fc-ev-n">' + esc(arg.event.title) + '</div>' + (showDoctor ? '<div class="fc-ev-d">' + esc(p.doctor) + '</div>' : '') + '</div>' };
        },
        eventDidMount: arg => { const p = arg.event.extendedProps; if (arg.event.display !== 'background') arg.el.title = p.patient + ' · ' + p.phone + '\n' + p.doctor + ' · ' + p.statusLabel + (p.type ? ' · ' + p.type : '') + (p.reason ? '\n' + p.reason : ''); },
        eventClick: info => { info.jsEvent.preventDefault(); if (info.event.display !== 'background') showDetail(info.event); },

        // click an empty time (or drag over several) to book it
        dateClick: info => { if (CAN_MANAGE && !info.allDay) openBook(info.date, slotMinutes); else if (CAN_MANAGE) openBook(info.date, 0, true); },
        select: info => {
            const mins = Math.round((info.end - info.start) / 60000);
            // a single click is handled by dateClick; this is only for dragging over several slots
            if (!CAN_MANAGE || info.allDay || mins <= 15) { calendar.unselect(); return; }
            openBook(info.start, DURATIONS.filter(d => d <= mins).pop() || slotMinutes);
        },
        selectAllow: s => s.start.getTime() >= nowMs() - 5 * 60000,
        eventAllow: d => d.start.getTime() >= nowMs() - 5 * 60000,

        // drag an appointment to another day or time
        eventDrop: info => {
            const ev = info.event;
            const send = extra => fetch(URLS.reschedule.replace('__ID__', ev.id), {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(Object.assign({ appointment_date: u2ymd(ev.start), appointment_time: u2hm(ev.start) }, extra || {})),
            }).then(async r => ({ status: r.status, data: await r.json().catch(() => ({})) }));
            const done = ({ status, data }, retry) => {
                if (status === 200 && data.success) { toastr.success(data.message); calendar.refetchEvents(); return; }
                const msg = (data.errors && Object.values(data.errors)[0] && Object.values(data.errors)[0][0]) || data.message || window.t('Could not move the appointment.');
                if (!retry && /already has/i.test(msg)) {
                    confirmAction({ title: window.t('The doctor is busy then'), text: msg.replace(/\s*Pick another time.*$/, '') + ' ' + window.t('Move it anyway?'), confirmText: window.t('Yes, move it') })
                        .then(ok => { if (!ok) { info.revert(); return; } send({ allow_overlap: 1 }).then(r => done(r, true)); });
                    return;
                }
                info.revert(); toastr.error(msg);
            };
            send().then(r => done(r)).catch(() => { info.revert(); toastr.error(window.t('Could not reach the server. Nothing was changed.')); });
        },

        datesSet: () => save(),
    }, toolbars()));
    calendar.render();

    function save() {
        const o = { view: calendar.view.type, date: u2ymd(calendar.getDate()) };
        ['doctor', 'branch', 'status', 'type'].forEach(k => o[k] = $('#f_' + k).val() || '');
        try { localStorage.setItem(KEY, JSON.stringify(o)); } catch (e) {}
    }
    window.addEventListener('resize', () => { const t = toolbars(); calendar.setOption('headerToolbar', t.headerToolbar); calendar.setOption('footerToolbar', t.footerToolbar); });

    $('#f_doctor, #f_branch, #f_status, #f_type').on('change', () => { save(); calendar.refetchEvents(); });
    $('#f_date').on('change', function () { if (this.value) calendar.gotoDate(this.value); });
    $('#f_reset').on('click', () => { $('#f_doctor, #f_branch, #f_status, #f_type, #f_date').val(''); save(); calendar.refetchEvents(); });

    // ---- booking ----
    function openBook(date, minutes, wholeDay) {
        if (wholeDay ? u2ymd(date) < u2ymd(new Date(nowMs())) : date.getTime() < nowMs() - 5 * 60000) { toastr.warning('That time has already passed.'); return; }
        window.openBookAppointment({ date: u2ymd(date), time: wholeDay ? '' : u2hm(date), doctorId: $('#f_doctor').val() || '', duration: minutes || slotMinutes });
    }
    // the shared booking pop-up calls this when it saves: redraw the calendar instead of leaving it
    window.onAppointmentBooked = (data, opts) => {
        toastr.success((data && data.message) || 'Appointment booked.');
        if (opts && opts.enquiry) { setTimeout(() => window.location.reload(), 900); return; }   // the request list changed too
        calendar.refetchEvents();
    };

    // ---- details of one appointment ----
    const detailEl = document.getElementById('apptDetail');
    function showDetail(ev) {
        const p = ev.extendedProps;
        $('#dtTitle').text(p.patient); $('#dtNumber').text(p.number);
        $('#dtBadge').text(p.statusLabel).css({ background: ev.backgroundColor, color: '#fff' });
        $('#dtBody').html('<dl class="row detail-list mb-0">'
            + '<dt class="col-4">Patient</dt><dd class="col-8"><a href="' + esc(p.patientUrl) + '">' + esc(p.patient) + '</a> <span class="text-muted">' + esc(p.uhid) + '</span><div><a href="tel:+91' + esc(p.phone) + '"><i class="bi bi-telephone me-1"></i>' + esc(p.phone) + '</a></div></dd>'
            + '<dt class="col-4">When</dt><dd class="col-8">' + esc(p.dateLabel) + ' · ' + esc(p.timeLabel) + ' <span class="text-muted">(' + p.minutes + ' min)</span></dd>'
            + '<dt class="col-4">Doctor</dt><dd class="col-8">' + esc(p.doctor) + '</dd>'
            + (p.branch ? '<dt class="col-4">Branch</dt><dd class="col-8">' + esc(p.branch) + '</dd>' : '')
            + (p.type ? '<dt class="col-4">Type</dt><dd class="col-8">' + esc(p.type) + '</dd>' : '')
            + '<dt class="col-4">Reason</dt><dd class="col-8">' + (p.reason ? esc(p.reason) : '—') + '</dd></dl>');

        const open = p.status === 'scheduled' || p.status === 'confirmed';
        const btns = [];
        btns.push('<a class="btn btn-sm btn-outline-primary" href="' + esc(p.url) + '"><i class="bi bi-box-arrow-up-right me-1"></i>Open</a>');
        if (p.can.manage && p.status === 'scheduled') btns.push('<button type="button" class="btn btn-sm btn-success" data-do="confirm"><i class="bi bi-check2-circle me-1"></i>Confirm</button>');
        if (p.can.manage && open && p.isToday) btns.push('<button type="button" class="btn btn-sm btn-primary" data-do="checkin"><i class="bi bi-box-arrow-in-right me-1"></i>Arrived</button>');
        if (p.can.complete) btns.push('<button type="button" class="btn btn-sm btn-info text-white" data-do="complete"><i class="bi bi-check-all me-1"></i>Completed</button>');
        if (p.can.manage && open && p.isPast) btns.push('<button type="button" class="btn btn-sm btn-outline-danger" data-do="noshow"><i class="bi bi-person-x me-1"></i>No-show</button>');
        if (p.can.manage && open) btns.push('<a class="btn btn-sm btn-outline-secondary" href="' + esc(p.editUrl) + '"><i class="bi bi-pencil me-1"></i>Edit</a>');
        if (p.can.manage && open) btns.push('<button type="button" class="btn btn-sm btn-outline-danger" data-do="cancel"><i class="bi bi-x-circle me-1"></i>Cancel</button>');
        $('#dtActions').html(btns.join('')).data('event', p);
        bootstrap.Modal.getOrCreateInstance(detailEl).show();
    }
    // Confirm, cancel and the rest use the same pop-ups as the list. Close this one first so two pop-ups never stack.
    $('#dtActions').on('click', '[data-do]', function () {
        const p = $('#dtActions').data('event'), what = $(this).data('do');
        const $tmp = $('<button type="button" hidden>').appendTo('body');
        if (what === 'confirm') $tmp.addClass('js-confirm-appt').attr({ 'data-url': p.confirmUrl, 'data-name': p.patient });
        if (what === 'cancel') $tmp.addClass('js-cancel-appt').attr({ 'data-url': p.cancelUrl, 'data-name': p.patient });
        if (what === 'checkin') $tmp.addClass('js-action').attr({ 'data-url': p.checkInUrl, 'data-method': 'POST', 'data-title': 'Check in ' + p.patient + '?', 'data-text': 'This opens today’s visit with ' + p.doctor + '.', 'data-confirm': 'Yes, check in' });
        if (what === 'complete') $tmp.addClass('js-action').attr({ 'data-url': p.completeUrl, 'data-method': 'POST', 'data-title': 'Mark as completed?', 'data-text': p.patient + ' has been seen by ' + p.doctor + '.', 'data-confirm': 'Yes, completed' });
        if (what === 'noshow') $tmp.addClass('js-action').attr({ 'data-url': p.noShowUrl, 'data-method': 'POST', 'data-title': 'Mark as no-show?', 'data-text': p.patient + ' did not come.', 'data-confirm': 'Yes, no-show' });
        $(detailEl).one('hidden.bs.modal', () => { $tmp.trigger('click'); setTimeout(() => $tmp.remove(), 500); });
        bootstrap.Modal.getInstance(detailEl).hide();
    });
})();
</script>
@endpush
