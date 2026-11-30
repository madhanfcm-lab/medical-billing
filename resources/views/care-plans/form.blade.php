@extends('layouts.app')
@php $editing = $plan->exists; @endphp
@section('title', $editing ? __('Change care plan') : __('New care plan'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('care-plans.index', $patient) }}">{{ __('Care plans') }}</a></li><li class="breadcrumb-item active">{{ $editing ? __('Change') : __('New') }}</li>@endsection

@section('content')
@php
    $old = old('items');
    $rows = is_array($old) ? array_values($old) : ($editing ? $plan->items->where('status', '!=', \App\Enums\CarePlanItemStatus::Cancelled)->map(fn ($i) => ['id' => $i->id, 'service_id' => $i->service_id, 'description' => $i->description, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'notes' => $i->notes, 'billed' => $i->invoiceItem !== null])->values()->all() : [[]]);
    $rows = $rows === [] ? [[]] : $rows;
@endphp
@include('partials.allergy-banner', ['patient' => $patient])
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach (array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ $editing ? route('care-plans.update', [$patient, $plan]) : route('care-plans.store', $patient) }}" class="card" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-12"><strong>{{ $patient->name }}</strong> <span class="text-muted">{{ $patient->uhid }}</span></div>
        <div class="col-md-6"><label class="form-label" for="title">{{ __('Plan title') }} <span class="text-danger">*</span></label><input id="title" name="title" class="form-control" maxlength="150" required value="{{ old('title', $plan->title) }}" placeholder="{{ __('e.g. Cataract surgery, right eye') }}"></div>
        @if ($specialties->count() > 1)
        <div class="col-md-3"><label class="form-label" for="specialty">{{ __('Specialty') }}</label><select id="specialty" name="specialty" class="form-select"><option value="">—</option>@foreach ($specialties as $sp)<option value="{{ $sp->value }}" @selected(old('specialty', $plan->specialty) === $sp->value)>{{ $sp->label() }}</option>@endforeach</select></div>
        @endif
        <div class="col-md-3"><label class="form-label" for="visit_id">{{ __('Visit (optional)') }}</label><select id="visit_id" name="visit_id" class="form-select"><option value="">—</option>@foreach ($visits as $v)<option value="{{ $v->id }}" @selected((int) old('visit_id', $plan->visit_id) === $v->id)>{{ format_date($v->visit_date) }}</option>@endforeach</select></div>
        @if ($ownDoctorId)<input type="hidden" name="doctor_id" value="{{ $ownDoctorId }}">
        @else<div class="col-md-4"><label class="form-label" for="doctor_id">{{ __('Doctor') }}</label><select id="doctor_id" name="doctor_id" class="form-select"><option value="">—</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((int) old('doctor_id', $plan->doctor_id) === $d->id)>{{ $d->name }}</option>@endforeach</select></div>@endif

        <div class="col-12">
            <h2 class="h6">{{ __('Procedures') }} <span class="text-danger">*</span></h2>
            <div class="small text-muted mb-2">{{ __('Pick from your service list to use its price, or type the procedure and its price. Prices are copied now, so a later price change does not change this plan.') }}</div>
            <div id="cp-rows">
                @foreach ($rows as $n => $row)
                    <div class="row g-2 align-items-end mb-2 cp-row border rounded p-2">
                        <input type="hidden" name="items[{{ $n }}][id]" value="{{ $row['id'] ?? '' }}">
                        <div class="col-12 col-md-4"><label class="form-label small mb-0">{{ __('From the service list') }}</label>
                            <select name="items[{{ $n }}][service_id]" class="form-select form-select-sm cp-service" @disabled(! empty($row['billed']))><option value="">—</option>@foreach ($services as $s)<option value="{{ $s->id }}" data-price="{{ $s->default_price }}" data-name="{{ $s->name }}" @selected((int) ($row['service_id'] ?? 0) === $s->id)>{{ $s->name }} · {{ money($s->default_price) }}</option>@endforeach</select>
                            @if (! empty($row['billed']))<input type="hidden" name="items[{{ $n }}][service_id]" value="{{ $row['service_id'] ?? '' }}">@endif</div>
                        <div class="col-12 col-md-3"><label class="form-label small mb-0">{{ __('Procedure') }}</label><input name="items[{{ $n }}][description]" class="form-control form-control-sm cp-desc" maxlength="200" value="{{ $row['description'] ?? '' }}" @readonly(! empty($row['billed']))></div>
                        <div class="col-4 col-md-1"><label class="form-label small mb-0">{{ __('Qty') }}</label><input type="number" min="1" max="999" name="items[{{ $n }}][quantity]" class="form-control form-control-sm" value="{{ $row['quantity'] ?? 1 }}" @readonly(! empty($row['billed']))></div>
                        <div class="col-4 col-md-2"><label class="form-label small mb-0">{{ __('Price (₹)') }}</label><input type="number" min="0" step="0.01" name="items[{{ $n }}][unit_price]" class="form-control form-control-sm cp-price" value="{{ $row['unit_price'] ?? '' }}" @readonly(! empty($row['billed']))></div>
                        <div class="col-4 col-md-2 text-end">@if (! empty($row['billed']))<span class="badge bg-success">{{ __('Billed') }}</span>@else<button type="button" class="btn btn-sm btn-outline-danger cp-remove" aria-label="{{ __('Remove this procedure') }}"><i class="bi bi-x-lg"></i></button>@endif</div>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" id="cp-add"><i class="bi bi-plus-lg me-1"></i>{{ __('Add a procedure') }}</button>
        </div>
        <div class="col-12"><label class="form-label" for="notes">{{ __('Notes (optional)') }}</label><textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-control">{{ old('notes', $plan->notes) }}</textarea></div>
    </div>
    <div class="card-footer d-flex justify-content-end gap-2"><a class="btn btn-light" href="{{ $editing ? route('care-plans.show', [$patient, $plan]) : route('care-plans.index', $patient) }}">{{ __('Cancel') }}</a><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>{{ __('Save plan') }}</button></div>
</form>
<template id="cp-template">
    <div class="row g-2 align-items-end mb-2 cp-row border rounded p-2">
        <input type="hidden" name="items[__I__][id]" value="">
        <div class="col-12 col-md-4"><label class="form-label small mb-0">{{ __('From the service list') }}</label><select name="items[__I__][service_id]" class="form-select form-select-sm cp-service"><option value="">—</option>@foreach ($services as $s)<option value="{{ $s->id }}" data-price="{{ $s->default_price }}" data-name="{{ $s->name }}">{{ $s->name }} · {{ money($s->default_price) }}</option>@endforeach</select></div>
        <div class="col-12 col-md-3"><label class="form-label small mb-0">{{ __('Procedure') }}</label><input name="items[__I__][description]" class="form-control form-control-sm cp-desc" maxlength="200"></div>
        <div class="col-4 col-md-1"><label class="form-label small mb-0">{{ __('Qty') }}</label><input type="number" min="1" max="999" name="items[__I__][quantity]" class="form-control form-control-sm" value="1"></div>
        <div class="col-4 col-md-2"><label class="form-label small mb-0">{{ __('Price (₹)') }}</label><input type="number" min="0" step="0.01" name="items[__I__][unit_price]" class="form-control form-control-sm cp-price"></div>
        <div class="col-4 col-md-2 text-end"><button type="button" class="btn btn-sm btn-outline-danger cp-remove" aria-label="{{ __('Remove this procedure') }}"><i class="bi bi-x-lg"></i></button></div>
    </div>
</template>
@endsection

@push('scripts')
<script>
(function () {
    var box = document.getElementById('cp-rows'), next = box.querySelectorAll('.cp-row').length;
    document.getElementById('cp-add').addEventListener('click', function () {
        var html = document.getElementById('cp-template').innerHTML.replace(/__I__/g, next++);
        box.insertAdjacentHTML('beforeend', html);
        var last = box.lastElementChild; var s = last.querySelector('.cp-service'); if (s) s.focus();
    });
    box.addEventListener('click', function (e) {
        var b = e.target.closest('.cp-remove'); if (!b) return;
        var rows = box.querySelectorAll('.cp-row'); if (rows.length > 1) b.closest('.cp-row').remove();
    });
    box.addEventListener('change', function (e) {
        if (!e.target.classList.contains('cp-service')) return;
        var o = e.target.selectedOptions[0], row = e.target.closest('.cp-row'); if (!o || !o.value) return;
        row.querySelector('.cp-desc').value = o.dataset.name; row.querySelector('.cp-price').value = o.dataset.price;
    });
})();
</script>
@endpush
