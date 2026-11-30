{{-- Diagnoses card of the consultation form. The primary diagnosis is the template's "diagnosis" field above; here: its code and notes, and any additional diagnoses (saved as rows). --}}
@php
    $existing = $consultation->exists ? $consultation->diagnoses()->get() : collect();
    $primaryRow = $existing->firstWhere('is_primary', true);
    $extra = old('diagnoses') !== null
        ? array_values((array) old('diagnoses'))
        : $existing->where('is_primary', false)->map(fn ($d) => ['diagnosis' => $d->diagnosis, 'code' => $d->code, 'notes' => $d->notes])->values()->all();
    $extra = $extra === [] ? [] : $extra;
    $max = \App\Http\Requests\Consultations\SaveConsultationRequest::MAX_DIAGNOSES;
@endphp
<div class="card mb-3 consultation-section" data-dx>
    <div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Diagnoses') }}</span><span class="small text-muted">{{ __('Primary diagnosis is entered above') }}</span></div>
    <div class="card-body">
        <div class="row g-2 mb-3">
            <div class="col-md-4">
                <label class="form-label mb-1" for="dx-primary-code">{{ __('Primary diagnosis code (optional)') }}</label>
                <input type="text" id="dx-primary-code" name="primary_diagnosis_code" class="form-control form-control-sm @error('primary_diagnosis_code') is-invalid @enderror" maxlength="30" placeholder="{{ __('e.g. ICD code') }}" value="{{ old('primary_diagnosis_code', $primaryRow?->code) }}">
                @error('primary_diagnosis_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-8">
                <label class="form-label mb-1" for="dx-primary-notes">{{ __('Notes on the primary diagnosis') }}</label>
                <input type="text" id="dx-primary-notes" name="primary_diagnosis_notes" class="form-control form-control-sm" maxlength="1000" value="{{ old('primary_diagnosis_notes', $primaryRow?->notes) }}">
            </div>
        </div>
        <div class="fw-semibold mb-1">{{ __('Additional diagnoses') }}</div>
        @error('diagnoses')<div class="text-danger small mb-1">{{ $message }}</div>@enderror
        <div data-dx-list data-next="{{ count($extra) }}" data-max="{{ $max }}">
            @foreach ($extra as $i => $row)
                @include('consultations._diagnosis-row', ['i' => $i, 'row' => $row])
            @endforeach
        </div>
        <template data-dx-template>@include('consultations._diagnosis-row', ['i' => '__INDEX__', 'row' => []])</template>
        <button type="button" class="btn btn-sm btn-outline-primary mt-1" data-dx-add><i class="bi bi-plus-lg me-1"></i>{{ __('Add diagnosis') }}</button>
        <datalist id="dx-suggestions"></datalist>
    </div>
</div>
@push('scripts')
<script>
(function () {
    var box = document.querySelector('[data-dx]'); if (!box) { return; }
    var list = box.querySelector('[data-dx-list]'), tpl = box.querySelector('[data-dx-template]'), dl = document.getElementById('dx-suggestions');
    box.querySelector('[data-dx-add]').addEventListener('click', function () {
        var n = parseInt(list.dataset.next, 10), max = parseInt(list.dataset.max, 10);
        if (list.children.length >= max) { return; }
        list.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__INDEX__/g, n)); list.dataset.next = n + 1;
        var f = list.lastElementChild.querySelector('input'); if (f) { f.focus(); }
    });
    list.addEventListener('click', function (e) { var b = e.target.closest('[data-dx-remove]'); if (b) { b.closest('[data-dx-row]').remove(); } });
    // Suggestions: diagnoses this clinic has written before (never a list of invented codes).
    var timer, url = @json(route('consultations.diagnosis-suggestions'));
    function suggest(input) {
        clearTimeout(timer);
        var q = input.value.trim(); if (q.length < 2) { return; }
        timer = setTimeout(function () {
            fetch(url + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (rows) { dl.innerHTML = ''; rows.forEach(function (t) { var o = document.createElement('option'); o.value = t; dl.appendChild(o); }); })
                .catch(function () {});
        }, 200);
    }
    document.addEventListener('input', function (e) { if (e.target.matches('[data-dx-input], #f-diagnosis')) { e.target.setAttribute('list', 'dx-suggestions'); suggest(e.target); } });
})();
</script>
@endpush
