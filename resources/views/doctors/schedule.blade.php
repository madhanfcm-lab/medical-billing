@extends('layouts.app')
@section('title', 'Working hours · '.$doctor->name)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('doctors.index') }}">{{ __('Doctors') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Working hours') }}</li>
@endsection
@section('actions')
    <a href="{{ route('appointments.calendar') }}" class="btn btn-outline-secondary"><i class="bi bi-calendar3 me-1"></i>{{ __('Calendar') }}</a>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
@if (! $hasAnySchedule)
    <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i><strong>{{ $doctor->name }}</strong> {{ __('has no working hours yet, so any time can be booked. Once you save a week below, bookings are only accepted inside those hours.') }}</div>
@endif

@if ($branches->isEmpty())
    <div class="alert alert-warning">{{ __('There is no active branch yet. Add a branch first.') }}</div>
@else
<ul class="nav nav-pills mb-3">
    @foreach ($branches as $b)
        <li class="nav-item"><a class="nav-link @if ($branch && $b->id === $branch->id) active @endif" href="{{ route('doctors.schedule', ['doctor' => $doctor, 'branch' => $b->id]) }}">{{ $b->name }}</a></li>
    @endforeach
</ul>

<div class="row g-3">
    <div class="col-xl-8">
        <form method="POST" action="{{ route('doctors.schedule.update', $doctor) }}" class="card" novalidate>
            @csrf @method('PUT')
            <input type="hidden" name="branch_id" value="{{ $branch->id }}">
            <div class="card-header">{{ __('Usual week at :v1', ['v1' => $branch->name]) }}</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 schedule-table">
                    <thead><tr><th>{{ __('Day') }}</th><th>{{ __('Works') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('Break from') }}</th><th>{{ __('Break to') }}</th><th>{{ __('Slot') }}</th></tr></thead>
                    <tbody>
                    @foreach (\App\Models\DoctorSchedule::WEEKDAYS as $n => $name)
                        @php
                            $row = $week->get($n);
                            $on = old("days.$n.enabled", $row ? 1 : ($hasAnySchedule ? 0 : ($n <= 6 ? 1 : 0)));
                            $val = fn ($k, $default) => old("days.$n.$k", $row ? \App\Models\DoctorSchedule::hm($row->{$k === 'start' ? 'start_time' : ($k === 'end' ? 'end_time' : $k)}) : $default);
                        @endphp
                        <tr>
                            <td class="fw-semibold">{{ $name }}</td>
                            <td><div class="form-check form-switch mb-0"><input class="form-check-input js-day-on" type="checkbox" role="switch" name="days[{{ $n }}][enabled]" value="1" id="d{{ $n }}" @checked($on) aria-label="{{ $name }} is a working day"></div></td>
                            <td><input type="time" class="form-control form-control-sm" name="days[{{ $n }}][start]" value="{{ $val('start', '09:00') }}" @disabled(! $on)></td>
                            <td><input type="time" class="form-control form-control-sm" name="days[{{ $n }}][end]" value="{{ $val('end', '17:00') }}" @disabled(! $on)></td>
                            <td><input type="time" class="form-control form-control-sm" name="days[{{ $n }}][break_start]" value="{{ $val('break_start', '') }}" @disabled(! $on)></td>
                            <td><input type="time" class="form-control form-control-sm" name="days[{{ $n }}][break_end]" value="{{ $val('break_end', '') }}" @disabled(! $on)></td>
                            <td><select class="form-select form-select-sm" name="days[{{ $n }}][slot]" @disabled(! $on)>@foreach (\App\Models\DoctorSchedule::SLOT_MINUTES as $m)<option value="{{ $m }}" @selected((int) old("days.$n.slot", $row?->slot_minutes ?? 15) === $m)>{{ __(':v1 min', ['v1' => $m]) }}</option>@endforeach</select></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="small text-muted">{{ __('Switch a day off to stop bookings that day. Leave both break boxes empty for no break. Existing appointments are never changed by saving.') }}</span>
                <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save working hours') }}</button>
            </div>
        </form>
    </div>

    <div class="col-xl-4">
        <div class="card mb-3">
            <div class="card-header">{{ __('Add leave or blocked time') }}</div>
            <form method="POST" action="{{ route('doctors.time-offs.store', $doctor) }}" class="card-body row g-2" novalidate>
                @csrf
                <input type="hidden" name="current_branch" value="{{ $branch->id }}">
                <div class="col-6"><label class="form-label small mb-1" for="from_date">{{ __('From day') }}</label><input type="date" class="form-control form-control-sm" name="from_date" id="from_date" value="{{ old('from_date') }}" required></div>
                <div class="col-6"><label class="form-label small mb-1" for="from_time">{{ __('Time (optional)') }}</label><input type="time" class="form-control form-control-sm" name="from_time" id="from_time" value="{{ old('from_time') }}"></div>
                <div class="col-6"><label class="form-label small mb-1" for="to_date">{{ __('To day') }}</label><input type="date" class="form-control form-control-sm" name="to_date" id="to_date" value="{{ old('to_date') }}" required></div>
                <div class="col-6"><label class="form-label small mb-1" for="to_time">{{ __('Time (optional)') }}</label><input type="time" class="form-control form-control-sm" name="to_time" id="to_time" value="{{ old('to_time') }}"></div>
                <div class="col-12 form-text mt-0">{{ __('Leave the times empty for whole days.') }}</div>
                <div class="col-6"><label class="form-label small mb-1" for="kind">{{ __('Type') }}</label><select class="form-select form-select-sm" name="kind" id="kind">@foreach (\App\Models\DoctorTimeOff::KINDS as $v => $l)<option value="{{ $v }}" @selected(old('kind') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div class="col-6"><label class="form-label small mb-1" for="toff_branch">{{ __('Applies to') }}</label><select class="form-select form-select-sm" name="branch_id" id="toff_branch"><option value="">{{ __('Every branch') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected((string) old('branch_id') === (string) $b->id)>{{ __(':v1 only', ['v1' => $b->name]) }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label small mb-1" for="reason">{{ __('Reason (optional)') }}</label><input class="form-control form-control-sm" name="reason" id="reason" maxlength="255" value="{{ old('reason') }}" placeholder="{{ __('e.g. Conference, family function') }}"></div>
                <div class="col-12"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-plus-lg me-1"></i>{{ __('Add') }}</button></div>
            </form>
        </div>

        <div class="card">
            <div class="card-header">{{ __('Upcoming leave and blocked time') }}</div>
            <ul class="list-group list-group-flush">
                @forelse ($timeOffs as $off)
                    <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                        <div class="small"><span class="badge {{ $off->kind === 'leave' ? 'bg-warning text-dark' : 'bg-secondary' }}">{{ $off->kind_label }}</span>
                            <div class="fw-semibold mt-1">{{ $off->starts_at->format('d-m-Y h:i A') }} → {{ $off->ends_at->format('d-m-Y h:i A') }}</div>
                            <div class="text-muted">{{ $off->branch?->name ?? 'Every branch' }}@if ($off->reason) · {{ $off->reason }}@endif</div></div>
                        <button type="button" class="btn btn-sm btn-outline-danger js-action" title="{{ __('Remove') }}" data-url="{{ route('doctors.time-offs.destroy', $off) }}" data-method="DELETE" data-title="{{ __('Remove this time off?') }}" data-text="Bookings will be accepted again in that period." data-confirm="Yes, remove"><i class="bi bi-trash"></i></button>
                    </li>
                @empty
                    <li class="list-group-item text-muted small">{{ __('Nothing upcoming.') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
// a day that is switched off has nothing to fill in
$('.js-day-on').on('change', function () { $(this).closest('tr').find('input[type=time], select').prop('disabled', !this.checked); });
</script>
@endpush
