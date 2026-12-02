@extends('layouts.app')
@section('title', __('Attendance'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Attendance') }}</li>@endsection
@section('actions')
    <a href="{{ route('attendance.monthly', ['month' => $date->format('Y-m')]) }}" class="btn btn-outline-secondary"><i class="bi bi-grid-3x3-gap me-1"></i>{{ __('Monthly report') }}</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger shadow-sm"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

{{-- Material Date Navigation Bar --}}
<div class="card mb-3 shadow-sm border-0">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3 py-2 px-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <div class="btn-group" role="group">
                <a class="btn btn-light btn-sm" href="{{ route('attendance.index', ['date' => $date->copy()->subDay()->toDateString()]) }}" title="{{ __('Previous day') }}"><i class="bi bi-chevron-left"></i></a>
                <a class="btn btn-light btn-sm @if ($date->isToday()) disabled @endif" href="{{ route('attendance.index', ['date' => $date->copy()->addDay()->toDateString()]) }}" title="{{ __('Next day') }}"><i class="bi bi-chevron-right"></i></a>
            </div>

            <div class="position-relative" style="min-width:160px; max-width:180px;">
                <input type="date" id="dateSel" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control form-control-sm" title="{{ __('Pick date') }}">
            </div>

            @unless ($date->isToday())
                <a class="btn btn-sm btn-outline-primary" href="{{ route('attendance.index') }}"><i class="bi bi-calendar2-event me-1"></i>{{ __('Today') }}</a>
            @endunless

            <div class="d-flex align-items-center gap-2 ms-sm-2">
                <span class="fw-bold fs-6">{{ $date->translatedFormat('l, d-m-Y') }}</span>
                @if ($date->isToday())
                    <span class="badge bg-success-subtle text-success border border-success-subtle d-inline-flex align-items-center gap-1 py-1 px-2">
                        <span class="live-dot"></span>{{ __('Today') }}
                    </span>
                @endif
            </div>
        </div>

        {{-- Hidden chips container for test compatibility and summary counters --}}
        <div class="d-flex flex-wrap gap-2" id="chips">
            @foreach ($statuses as $s)
                <span class="badge bg-{{ $s->tone() }}-subtle text-{{ $s->tone() }}-emphasis fs-6" data-count="{{ $s->value }}">{{ $s->code() }}: {{ $counts[$s->value] ?? 0 }}</span>
            @endforeach
            <span class="badge bg-secondary-subtle text-secondary-emphasis fs-6" data-count="unmarked">{{ __('Not marked: :v1', ['v1' => $counts['unmarked'] ?? 0]) }}</span>
        </div>
    </div>
</div>

@unless ($editable)
    <div class="alert alert-warning shadow-sm d-flex align-items-center gap-2"><i class="bi bi-lock-fill fs-5"></i><div>{{ __('This date is read-only for you. Only an admin can change attendance older than :v1 days.', ['v1' => \App\Services\AttendanceService::STAFF_EDIT_WINDOW_DAYS]) }}</div></div>
@elseif ($oldest)
    <div class="alert alert-light border shadow-sm small mb-3 d-flex align-items-center gap-2"><i class="bi bi-info-circle text-primary fs-6"></i><div>{{ __('You can mark or correct attendance from :v1 to today.', ['v1' => format_date($oldest)]) }}</div></div>
@endunless

{{-- Material KPI Summary Cards --}}
<div class="row g-2 mb-3" id="attendanceKpi">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="attendance-kpi-card shadow-sm h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="attendance-kpi-icon bg-primary-subtle text-primary"><i class="bi bi-people-fill"></i></div>
                <div>
                    <div class="attendance-kpi-label">{{ __('Total Staff') }}</div>
                    <div class="attendance-kpi-num" id="kpi-total">{{ $employees->count() }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="attendance-kpi-card shadow-sm h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="attendance-kpi-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></div>
                <div>
                    <div class="attendance-kpi-label text-success">{{ __('Present') }}</div>
                    <div class="attendance-kpi-num text-success" id="kpi-present">{{ $counts['present'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="attendance-kpi-card shadow-sm h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="attendance-kpi-icon bg-danger-subtle text-danger"><i class="bi bi-x-circle"></i></div>
                <div>
                    <div class="attendance-kpi-label text-danger">{{ __('Absent') }}</div>
                    <div class="attendance-kpi-num text-danger" id="kpi-absent">{{ $counts['absent'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="attendance-kpi-card shadow-sm h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="attendance-kpi-icon bg-warning-subtle text-warning"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="attendance-kpi-label text-warning">{{ __('Half Day') }}</div>
                    <div class="attendance-kpi-num text-warning" id="kpi-half_day">{{ $counts['half_day'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="attendance-kpi-card shadow-sm h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="attendance-kpi-icon bg-purple-subtle text-purple" style="background:rgba(139,92,246,.12); color:#8b5cf6;"><i class="bi bi-calendar2-x"></i></div>
                <div>
                    <div class="attendance-kpi-label" style="color:var(--leave-text);">{{ __('Leave') }}</div>
                    <div class="attendance-kpi-num" style="color:var(--leave-text);" id="kpi-leave">{{ $counts['leave'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="attendance-kpi-card shadow-sm h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="attendance-kpi-icon bg-secondary-subtle text-secondary"><i class="bi bi-dash-circle"></i></div>
                <div>
                    <div class="attendance-kpi-label">{{ __('Unmarked') }}</div>
                    <div class="attendance-kpi-num text-muted" id="kpi-unmarked">{{ $counts['unmarked'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>
</div>

<form method="POST" action="{{ route('attendance.store') }}" id="sheet" novalidate data-loading-form>
    @csrf
    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
    
    <div class="card shadow-sm border-0">
        {{-- Material Action Toolbar --}}
        <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
            <div class="d-flex align-items-center gap-2">
                <span class="fw-bold fs-6">{{ $employees->count() }} {{ \Illuminate\Support\Str::plural('employee', $employees->count()) }}</span>
                <div class="input-group input-group-sm ms-2" style="max-width:210px">
                    <span class="input-group-text bg-transparent border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="employeeFilter" class="form-control form-control-sm border-start-0" placeholder="{{ __('Filter staff...') }}">
                </div>
            </div>

            @if ($editable && $employees->isNotEmpty())
            <div class="d-flex align-items-center flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-success" id="markAll">
                    <i class="bi bi-check2-all me-1"></i>{{ __('Mark all present') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary" id="fillShiftTimes" title="{{ __('Set standard 09:00 AM - 05:00 PM shift') }}">
                    <i class="bi bi-clock me-1"></i>{{ __('Fill shift (09:00 - 17:00)') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="fillCurrentTime" title="{{ __('Set login time to current time') }}">
                    <i class="bi bi-stopwatch me-1"></i>{{ __('Set In time to Now') }}
                </button>
            </div>
            @endif
        </div>

        @if ($employees->isEmpty())
            <div class="card-body">@include('partials.empty', ['icon' => 'bi-people', 'text' => __('No active employees for this date. Add employees under Employees.')])</div>
        @else
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="attendanceTable">
                <thead>
                    <tr class="table-light text-uppercase small text-muted" style="letter-spacing:.03em;">
                        <th style="width:36px" class="text-center">#</th>
                        <th style="min-width:220px">{{ __('Employee') }}</th>
                        <th style="min-width:280px">{{ __('Attendance Status') }}</th>
                        <th style="min-width:140px">{{ __('Login Time (In)') }}</th>
                        <th style="min-width:140px">{{ __('Logout Time (Out)') }}</th>
                        <th style="min-width:180px">{{ __('Shift Remark') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($employees as $e)
                    @php
                        $rec = $records->get($e->id);
                        $cur = old("attendance.{$e->id}.status", $rec?->status?->value);
                        $curCheckIn = old("attendance.{$e->id}.check_in", $rec?->check_in);
                        $curCheckOut = old("attendance.{$e->id}.check_out", $rec?->check_out);
                        $curRemark = old("attendance.{$e->id}.remark", $rec?->remark);
                        $initials = collect(explode(' ', $e->name))->map(fn($w) => substr($w, 0, 1))->take(2)->join('');
                    @endphp
                    <tr class="attendance-row" data-name="{{ strtolower($e->name) }}" data-code="{{ strtolower($e->employee_code) }}">
                        <td class="text-muted text-center small">{{ $loop->iteration }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="avatar avatar-tone-{{ ($e->id % 6) + 1 }} rounded-circle text-uppercase" style="width:36px;height:36px;font-size:.85rem;">
                                    {{ $initials ?: 'EM' }}
                                </div>
                                <div>
                                    <div class="fw-bold text-dark">{{ $e->name }}</div>
                                    <div class="small text-muted d-flex align-items-center gap-1">
                                        <span class="badge bg-light text-secondary border px-1">{{ $e->employee_code }}</span>
                                        @if ($e->designation)<span>· {{ $e->designation }}</span>@endif
                                        @if (! $e->is_active)<span class="badge bg-danger-subtle text-danger">{{ __('inactive') }}</span>@endif
                                    </div>
                                    @if ($rec?->updater)
                                        <div class="small text-muted" style="font-size:.74rem;">
                                            <i class="bi bi-clock-history me-1"></i>{{ __('saved by :v1', ['v1' => $rec->updater->name]) }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="material-status-group" role="group">
                                @foreach ($statuses as $s)
                                    <input type="radio"
                                           class="btn-check js-status"
                                           name="attendance[{{ $e->id }}][status]"
                                           id="a{{ $e->id }}_{{ $s->value }}"
                                           value="{{ $s->value }}"
                                           @checked($cur === $s->value)
                                           @disabled(! $editable)
                                           autocomplete="off">
                                    <label class="btn btn-status-{{ $s->value }}" for="a{{ $e->id }}_{{ $s->value }}">
                                        @if ($s->value === 'present')<i class="bi bi-check2"></i>
                                        @elseif ($s->value === 'absent')<i class="bi bi-x-lg"></i>
                                        @elseif ($s->value === 'half_day')<i class="bi bi-hourglass-split"></i>
                                        @else<i class="bi bi-calendar2-minus"></i>
                                        @endif
                                        {{ $s->label() }}
                                    </label>
                                @endforeach
                            </div>
                        </td>
                        <td>
                            <div class="input-group input-group-sm" style="max-width:145px">
                                <input type="time"
                                       name="attendance[{{ $e->id }}][check_in]"
                                       id="in_{{ $e->id }}"
                                       value="{{ $curCheckIn }}"
                                       class="form-control form-control-sm time-pill-input js-time-in"
                                       placeholder="{{ __('HH:MM') }}"
                                       @disabled(! $editable)>
                                @if ($editable)
                                    <button type="button" class="btn btn-light border js-quick-now" data-target="in_{{ $e->id }}" title="{{ __('Set to current time') }}">
                                        <i class="bi bi-stopwatch"></i>
                                    </button>
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="input-group input-group-sm" style="max-width:145px">
                                <input type="time"
                                       name="attendance[{{ $e->id }}][check_out]"
                                       id="out_{{ $e->id }}"
                                       value="{{ $curCheckOut }}"
                                       class="form-control form-control-sm time-pill-input js-time-out"
                                       placeholder="{{ __('HH:MM') }}"
                                       @disabled(! $editable)>
                                @if ($editable)
                                    <button type="button" class="btn btn-light border js-quick-now" data-target="out_{{ $e->id }}" title="{{ __('Set to current time') }}">
                                        <i class="bi bi-stopwatch"></i>
                                    </button>
                                @endif
                            </div>
                        </td>
                        <td>
                            <input type="text"
                                   name="attendance[{{ $e->id }}][remark]"
                                   maxlength="255"
                                   value="{{ $curRemark }}"
                                   class="form-control form-control-sm"
                                   placeholder="{{ __('Optional note / reason') }}"
                                   @disabled(! $editable)>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        @if ($editable)
        <div class="card-footer bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-top">
            <div class="d-flex align-items-center gap-2">
                <span class="text-muted small"><i class="bi bi-info-circle me-1"></i>{{ __('Employees left unmarked are skipped.') }}</span>
                <span class="badge bg-light text-muted border small d-none d-md-inline-block">{{ __('Shortcuts: Ctrl+S to save') }}</span>
            </div>
            <button class="btn btn-primary px-4 py-2 fw-semibold shadow-sm" type="submit" id="btnSaveAttendance">
                <i class="bi bi-cloud-arrow-up-fill me-1"></i>{{ __('Save attendance') }}
            </button>
        </div>
        @endif
        @endif
    </div>
</form>
@endsection

@push('scripts')
<script>
$(function () {
    const labels = @json(collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->code()]));
    
    function nowTimeString() {
        const d = new Date();
        const hh = String(d.getHours()).padStart(2, '0');
        const mm = String(d.getMinutes()).padStart(2, '0');
        return hh + ':' + mm;
    }

    function updateCounters() {
        const counts = { present: 0, absent: 0, half_day: 0, leave: 0 };
        $('.js-status:checked').each(function () {
            const val = this.value;
            if (counts[val] !== undefined) counts[val]++;
        });
        const total = $('tbody tr.attendance-row').length;
        const marked = counts.present + counts.absent + counts.half_day + counts.leave;
        const unmarked = Math.max(0, total - marked);

        // Update Material KPI widgets
        $('#kpi-present').text(counts.present);
        $('#kpi-absent').text(counts.absent);
        $('#kpi-half_day').text(counts.half_day);
        $('#kpi-leave').text(counts.leave);
        $('#kpi-unmarked').text(unmarked);

        // Update legacy chips
        Object.keys(labels).forEach(k => {
            $('[data-count=' + k + ']').text(labels[k] + ': ' + (counts[k] || 0));
        });
        $('[data-count=unmarked]').text('Not marked: ' + unmarked);
    }

    // Auto-fill login time when status changes to present
    $(document).on('change', '.js-status', function () {
        updateCounters();
        if (this.checked && (this.value === 'present' || this.value === 'half_day')) {
            const $row = $(this).closest('tr');
            const $in = $row.find('.js-time-in');
            if (!$in.val()) {
                $in.val('09:00');
            }
        }
    });

    // Mark all present button
    $('#markAll').on('click', function () {
        $('.js-status[value=present]:not(:disabled)').prop('checked', true);
        $('.attendance-row').each(function () {
            const $in = $(this).find('.js-time-in');
            if (!$in.val()) $in.val('09:00');
        });
        updateCounters();
        if (typeof toastr !== 'undefined') {
            toastr.info('All active staff marked present with default 09:00 login time. Adjust any exceptions, then click Save.');
        }
    });

    // Quick shift auto-fill (09:00 to 17:00)
    $('#fillShiftTimes').on('click', function () {
        $('.attendance-row').each(function () {
            const $row = $(this);
            const status = $row.find('.js-status:checked').val();
            if (status === 'present' || !status) {
                if (!status) $row.find('.js-status[value=present]').prop('checked', true);
                $row.find('.js-time-in').val('09:00');
                $row.find('.js-time-out').val('17:00');
            }
        });
        updateCounters();
        if (typeof toastr !== 'undefined') {
            toastr.success('Standard shift 09:00 AM – 05:00 PM filled for staff.');
        }
    });

    // Set In time to current time
    $('#fillCurrentTime').on('click', function () {
        const cur = nowTimeString();
        $('.attendance-row').each(function () {
            const $row = $(this);
            const status = $row.find('.js-status:checked').val();
            if (status === 'present' || !status) {
                if (!status) $row.find('.js-status[value=present]').prop('checked', true);
                $row.find('.js-time-in').val(cur);
            }
        });
        updateCounters();
        if (typeof toastr !== 'undefined') {
            toastr.info('Login time set to ' + cur + ' for present staff.');
        }
    });

    // Individual "Now" clock button
    $(document).on('click', '.js-quick-now', function () {
        const targetId = $(this).data('target');
        $('#' + targetId).val(nowTimeString()).trigger('input');
    });

    // Date selector change
    $('#dateSel').on('change', function () {
        if (this.value) {
            location.href = @json(route('attendance.index')) + '?date=' + this.value;
        }
    });

    // Filter staff live as you type
    $('#employeeFilter').on('input', function () {
        const q = (this.value || '').toLowerCase().trim();
        $('tbody tr.attendance-row').each(function () {
            const name = $(this).data('name') || '';
            const code = $(this).data('code') || '';
            const match = !q || name.includes(q) || code.includes(q);
            $(this).toggle(match);
        });
    });

    // Keyboard shortcut Ctrl+S or Cmd+S to submit
    $(document).on('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            const $sheet = $('#sheet');
            if ($sheet.length && !$sheet.find('#btnSaveAttendance').is(':disabled')) {
                e.preventDefault();
                $sheet.trigger('submit');
            }
        }
    });

    updateCounters();
});
</script>
@endpush
