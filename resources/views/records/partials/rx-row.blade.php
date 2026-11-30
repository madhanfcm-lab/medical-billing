{{-- One medicine line of the prescription editor. Params: $i (index or __INDEX__), $row (array of stored values), $errors. --}}
@php
    $cfg = fn ($k) => config('prescribing.'.$k);
    $v = fn ($k, $d = '') => $row[$k] ?? $d;
    $err = fn ($k) => $i === '__INDEX__' ? '' : $errors->first('items.'.$i.'.'.$k);
    $name = fn ($k) => 'items['.$i.']['.$k.']';
    // A line written before structured fields existed has free-text frequency only: show it as "Other" so nothing is lost or reworded.
    $code = $v('frequency_code') ?: (filled($v('frequency')) ? 'other' : '');
    $field = 'form-control form-control-sm';
@endphp
<div class="card mb-3 rx-row" data-rx-row>
    <div class="card-header d-flex justify-content-between align-items-center py-2"><span class="fw-semibold">{{ __('Medicine') }} <span data-row-no>{{ is_numeric($i) ? $i + 1 : '' }}</span></span>
        <button type="button" class="btn btn-sm btn-outline-danger" data-rx-remove title="{{ __('Remove this medicine') }}" aria-label="{{ __('Remove this medicine') }}"><i class="bi bi-trash"></i></button></div>
    <div class="card-body">
        @if ($err('medicine_id'))<div class="text-danger small mb-2">{{ $err('medicine_id') }}</div>@endif
        <div class="row g-2">
            <div class="col-md-5 position-relative">
                <label class="form-label small mb-1">{{ __('Medicine') }} <span class="text-danger">*</span></label>
                <input type="hidden" name="{{ $name('medicine_id') }}" data-f="medicine_id" value="{{ $v('medicine_id') }}">
                <input type="text" name="{{ $name('drug') }}" data-f="drug" class="{{ $field }} @if ($err('drug')) is-invalid @endif" maxlength="150" autocomplete="off" placeholder="{{ __('Type to search the clinic\'s medicines, or write a name') }}" value="{{ $v('drug') }}">
                <div class="list-group position-absolute w-100 shadow-sm" style="z-index:5;left:0" data-results></div>
                <div class="form-text" data-linked @if (! $v('medicine_id')) hidden @endif><i class="bi bi-check-circle text-success"></i> {{ __('From the catalogue') }}</div>
            </div>
            <div class="col-md-2"><label class="form-label small mb-1">{{ __('Strength') }}</label><input type="text" name="{{ $name('strength') }}" data-f="strength" class="{{ $field }}" maxlength="60" placeholder="500 mg" value="{{ $v('strength') }}"></div>
            <div class="col-md-2"><label class="form-label small mb-1">{{ __('Form') }}</label>
                <select name="{{ $name('dosage_form') }}" data-f="dosage_form" class="form-select form-select-sm"><option value="">—</option>@foreach ($cfg('dosage_forms') as $k => $l)<option value="{{ $k }}" @selected($v('dosage_form') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small mb-1">{{ __('Route') }}</label>
                <select name="{{ $name('route') }}" data-f="route" class="form-select form-select-sm @if ($err('route')) is-invalid @endif"><option value="">—</option>@foreach ($cfg('routes') as $k => $l)<option value="{{ $k }}" @selected($v('route') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div class="col-12" data-inj-hint hidden><div class="small text-muted"><i class="bi bi-info-circle me-1"></i>{{ __('Injection: choose the route. This records what the doctor orders. It does not mean the injection was given.') }}</div></div>

            <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('Dose') }} <span class="text-danger">*</span></label><input type="number" step="0.01" min="0" name="{{ $name('dose_amount') }}" data-f="dose_amount" class="{{ $field }} @if ($err('dose_amount')) is-invalid @endif" value="{{ $v('dose_amount') }}" placeholder="1"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('Dose unit') }}</label>
                <select name="{{ $name('dose_unit') }}" data-f="dose_unit" class="form-select form-select-sm"><option value="">—</option>@foreach ($cfg('units') as $k => $l)<option value="{{ $k }}" @selected($v('dose_unit') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label small mb-1">{{ __('or write the dose') }}</label><input type="text" name="{{ $name('dosage') }}" data-f="dosage" class="{{ $field }}" maxlength="100" placeholder="{{ __('e.g. 1 tablet, half a teaspoon') }}" value="{{ $v('dose_amount') === '' || $v('dose_amount') === null ? $v('dosage') : '' }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">{{ __('How often') }} <span class="text-danger">*</span></label>
                <select name="{{ $name('frequency_code') }}" data-f="frequency_code" class="form-select form-select-sm @if ($err('frequency_code')) is-invalid @endif"><option value="">—</option>@foreach ($cfg('frequencies') as $k => $l)<option value="{{ $k }}" @selected($code === $k)>{{ __($l) }}</option>@endforeach</select></div>

            <div class="col-6 col-md-3" data-show-for="q_hours"><label class="form-label small mb-1">{{ __('Every how many hours') }}</label><input type="number" min="1" max="168" name="{{ $name('frequency_hours') }}" class="{{ $field }}" value="{{ $v('frequency_hours') }}" placeholder="8"></div>
            <div class="col-12 col-md-5" data-show-for="schedule">
                <label class="form-label small mb-1">{{ __('Morning – afternoon – night') }}</label>
                <div class="input-group input-group-sm">
                    <input type="number" step="0.5" min="0" max="20" name="{{ $name('sched_morning') }}" class="form-control" aria-label="{{ __('Morning') }}" placeholder="{{ __('Morning') }}" value="{{ $v('sched_morning') }}">
                    <input type="number" step="0.5" min="0" max="20" name="{{ $name('sched_afternoon') }}" class="form-control" aria-label="{{ __('Afternoon') }}" placeholder="{{ __('Afternoon') }}" value="{{ $v('sched_afternoon') }}">
                    <input type="number" step="0.5" min="0" max="20" name="{{ $name('sched_night') }}" class="form-control" aria-label="{{ __('Night') }}" placeholder="{{ __('Night') }}" value="{{ $v('sched_night') }}">
                </div></div>
            <div class="col-md-5" data-show-for="other"><label class="form-label small mb-1">{{ __('Describe how often') }}</label><input type="text" name="{{ $name('frequency') }}" class="{{ $field }}" maxlength="100" value="{{ $code === 'other' ? $v('frequency') : '' }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">{{ __('When') }}</label>
                <select name="{{ $name('timing') }}" data-f="timing" class="form-select form-select-sm"><option value="">—</option>@foreach ($cfg('timings') as $k => $l)<option value="{{ $k }}" @selected($v('timing') === $k)>{{ __($l) }}</option>@endforeach</select></div>

            <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('For how long') }}</label><input type="number" min="1" max="3650" name="{{ $name('duration_value') }}" data-f="duration_value" class="{{ $field }}" value="{{ $v('duration_value') }}" placeholder="5"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('Unit') }}</label>
                <select name="{{ $name('duration_unit') }}" class="form-select form-select-sm">@foreach ($cfg('duration_units') as $k => $l)<option value="{{ $k }}" @selected(($v('duration_unit') ?: 'days') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small mb-1">{{ __('or write it') }}</label><input type="text" name="{{ $name('duration') }}" class="{{ $field }}" maxlength="100" placeholder="{{ __('e.g. until finished') }}" value="{{ $v('duration_value') === '' || $v('duration_value') === null ? $v('duration') : '' }}"></div>
            <div class="col-md-5" data-duration-hint hidden><div class="small text-muted pt-4">{{ __('"As needed" and single doses need no duration.') }}</div></div>

            <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('Total quantity') }}</label><input type="number" step="0.01" min="0" name="{{ $name('quantity') }}" class="{{ $field }}" value="{{ $v('quantity') }}"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('Counted in') }}</label>
                <select name="{{ $name('quantity_unit') }}" data-f="quantity_unit" class="form-select form-select-sm"><option value="">—</option>@foreach ($cfg('units') as $k => $l)<option value="{{ $k }}" @selected($v('quantity_unit') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('Refills') }}</label><input type="number" min="0" max="12" name="{{ $name('refills') }}" class="{{ $field }}" value="{{ $v('refills') }}"></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1">{{ __('Start date') }}</label><input type="date" name="{{ $name('start_date') }}" class="{{ $field }}" value="{{ $v('start_date') ? \Illuminate\Support\Carbon::parse($v('start_date'))->toDateString() : '' }}"></div>

            <div class="col-md-6"><label class="form-label small mb-1">{{ __('Instructions for the patient') }}</label><input type="text" name="{{ $name('instructions') }}" class="{{ $field }}" maxlength="255" value="{{ $v('instructions') }}"></div>
            <div class="col-md-6"><label class="form-label small mb-1">{{ __('Additional notes (not printed)') }}</label><input type="text" name="{{ $name('notes') }}" class="{{ $field }}" maxlength="2000" value="{{ $v('notes') }}"></div>
        </div>
        @foreach (['dose_amount', 'dose_unit', 'frequency_hours', 'duration_value', 'quantity', 'refills', 'start_date', 'drug', 'frequency_code'] as $k)
            @if ($err($k))<div class="text-danger small mt-1">{{ $err($k) }}</div>@endif
        @endforeach
    </div>
</div>
