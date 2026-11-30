@extends('layouts.app')
@section('title', __('Medicines'))
@section('subtitle', __('The clinic\'s prescribing list. Doctors pick from it when they write a prescription. It does not change stock or billing.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Medicines') }}</li>@endsection
@section('actions')
    <button type="button" class="btn btn-primary" data-med-open="create"><i class="bi bi-plus-lg me-1"></i>{{ __('Add medicine') }}</button>
@endsection

@section('content')
@php
    $forms = config('prescribing.dosage_forms'); $routes = config('prescribing.routes'); $units = config('prescribing.units');
@endphp
@if ($errors->any() && old('_medicine_form'))
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<div class="card mb-3"><div class="card-body">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-6"><label class="form-label small" for="q">{{ __('Search') }}</label><input id="q" name="q" value="{{ $q }}" class="form-control" placeholder="{{ __('Name, generic name, brand, strength, manufacturer') }}"></div>
        <div class="col-md-3"><label class="form-label small" for="show">{{ __('Show') }}</label>
            <select id="show" name="show" class="form-select"><option value="active" @selected($show === 'active')>{{ __('In use') }}</option><option value="inactive" @selected($show === 'inactive')>{{ __('Switched off') }}</option><option value="all" @selected($show === 'all')>{{ __('All') }}</option></select></div>
        <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary">{{ __('Filter') }}</button><a href="{{ route('medicines.index') }}" class="btn btn-outline-secondary">{{ __('Reset') }}</a></div>
    </form>
</div></div>

<div class="card"><div class="card-body">
    @if ($medicines->isEmpty())
        <p class="text-muted mb-0">{{ __('No medicines yet. Add the medicines your doctors prescribe; a doctor can also type a name that is not listed.') }}</p>
    @else
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>{{ __('Medicine') }}</th><th>{{ __('Generic / brand') }}</th><th>{{ __('Form · route') }}</th><th>{{ __('Manufacturer') }}</th><th>{{ __('Stock item') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
            <tbody>
            @foreach ($medicines as $m)
                <tr>
                    <td><strong>{{ $m->name }}</strong>@if ($m->strength) <span class="text-muted">{{ $m->strength }}</span>@endif</td>
                    <td class="small">{{ $m->generic_name ?: '—' }}@if ($m->brand_name)<br><span class="text-muted">{{ $m->brand_name }}</span>@endif</td>
                    <td class="small">{{ $forms[$m->dosage_form] ?? '—' }}<br><span class="text-muted">{{ $routes[$m->route] ?? '—' }}</span></td>
                    <td class="small">{{ $m->manufacturer ?: '—' }}</td>
                    <td class="small">{{ $m->inventoryItem ? $m->inventoryItem->name.' ('.$m->inventoryItem->sku.')' : '—' }}</td>
                    <td><span class="badge bg-{{ $m->is_active ? 'success' : 'secondary' }}">{{ $m->is_active ? __('In use') : __('Switched off') }}</span></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-med-open="edit" data-action="{{ route('medicines.update', $m) }}" data-values="{{ json_encode($m->only(['name', 'generic_name', 'brand_name', 'strength', 'dosage_form', 'route', 'manufacturer', 'unit', 'inventory_item_id', 'pack_size', 'selling_price', 'gst_percent', 'hsn_code', 'is_active'])) }}">{{ __('Edit') }}</button>
                        <form method="post" action="{{ route('medicines.toggle', $m) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $m->is_active ? __('Switch off') : __('Use again') }}</button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        {{ $medicines->links() }}
    @endif
</div></div>

<div class="modal fade" id="medModal" tabindex="-1" aria-labelledby="medTitle" aria-hidden="true"><div class="modal-dialog modal-lg"><form method="post" id="medForm" class="modal-content" novalidate data-loading-form>
    @csrf <input type="hidden" name="_method" value="POST" id="medMethod"><input type="hidden" name="_medicine_form" value="1">
    <div class="modal-header"><h2 class="modal-title h5" id="medTitle">{{ __('Add medicine') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-8"><label class="form-label" for="m-name">{{ __('Name') }} <span class="text-danger">*</span></label><input id="m-name" name="name" class="form-control" maxlength="150" required value="{{ old('name') }}"><div class="form-text">{{ __('As the doctor will search for it, e.g. Paracetamol or Dolo.') }}</div></div>
        <div class="col-md-4"><label class="form-label" for="m-strength">{{ __('Strength') }}</label><input id="m-strength" name="strength" class="form-control" maxlength="60" placeholder="500 mg" value="{{ old('strength') }}"></div>
        <div class="col-md-6"><label class="form-label" for="m-generic">{{ __('Generic name') }}</label><input id="m-generic" name="generic_name" class="form-control" maxlength="150" value="{{ old('generic_name') }}"></div>
        <div class="col-md-6"><label class="form-label" for="m-brand">{{ __('Brand name') }}</label><input id="m-brand" name="brand_name" class="form-control" maxlength="150" value="{{ old('brand_name') }}"></div>
        <div class="col-md-4"><label class="form-label" for="m-form">{{ __('Dosage form') }}</label><select id="m-form" name="dosage_form" class="form-select"><option value="">—</option>@foreach ($forms as $k => $l)<option value="{{ $k }}" @selected(old('dosage_form') === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label" for="m-route">{{ __('Usual route') }}</label><select id="m-route" name="route" class="form-select"><option value="">—</option>@foreach ($routes as $k => $l)<option value="{{ $k }}" @selected(old('route') === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label" for="m-unit">{{ __('Counted in') }}</label><select id="m-unit" name="unit" class="form-select"><option value="">—</option>@foreach ($units as $k => $l)<option value="{{ $k }}" @selected(old('unit') === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label" for="m-maker">{{ __('Manufacturer') }}</label><input id="m-maker" name="manufacturer" class="form-control" maxlength="150" value="{{ old('manufacturer') }}"></div>
        @if (auth()->user()->can('inventory.view'))
            <div class="col-md-6"><label class="form-label" for="m-stock">{{ __('Linked stock item (optional)') }}</label>
                <select id="m-stock" name="inventory_item_id" class="form-select"><option value="">{{ __('Not linked') }}</option>@foreach ($items as $it)<option value="{{ $it->id }}" data-linked="{{ in_array($it->id, $linked, true) ? 1 : 0 }}" @selected((int) old('inventory_item_id') === $it->id)>{{ $it->name }} ({{ $it->sku }})</option>@endforeach</select>
                <div class="form-text">{{ __('Only needed if the clinic dispenses this medicine from stock. Prescribing never reads or changes stock.') }}</div></div>
            <div class="col-6 col-md-3"><label class="form-label" for="m-pack">{{ __('Units per stock unit') }}</label><input id="m-pack" name="pack_size" type="number" step="0.001" min="0.001" class="form-control" value="{{ old('pack_size', 1) }}"><div class="form-text">{{ __('E.g. 10 if stock is counted in strips of 10 tablets.') }}</div></div>
            <div class="col-6 col-md-3"><label class="form-label" for="m-price">{{ __('Selling price per unit') }}</label><input id="m-price" name="selling_price" type="number" step="0.01" min="0" class="form-control" value="{{ old('selling_price') }}"></div>
            <div class="col-6 col-md-3"><label class="form-label" for="m-gst">{{ __('GST %') }}</label><input id="m-gst" name="gst_percent" type="number" step="0.01" min="0" max="100" class="form-control" value="{{ old('gst_percent', 0) }}"></div>
            <div class="col-6 col-md-3"><label class="form-label" for="m-hsn">{{ __('HSN code') }}</label><input id="m-hsn" name="hsn_code" maxlength="20" class="form-control" value="{{ old('hsn_code') }}"></div>
        @endif
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" id="m-active" value="1" checked><label class="form-check-label" for="m-active">{{ __('In use (doctors can choose it)') }}</label></div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Save medicine') }}</button></div>
</form></div></div>
@endsection

@push('scripts')
<script>
(function () {
    var modalEl = document.getElementById('medModal'), form = document.getElementById('medForm');
    function open(mode, action, values) {
        form.reset();
        document.getElementById('medMethod').value = mode === 'edit' ? 'PUT' : 'POST';
        form.setAttribute('action', mode === 'edit' ? action : @json(route('medicines.store')));
        document.getElementById('medTitle').textContent = mode === 'edit' ? @json(__('Edit medicine')) : @json(__('Add medicine'));
        var map = { name: 'm-name', generic_name: 'm-generic', brand_name: 'm-brand', strength: 'm-strength', dosage_form: 'm-form', route: 'm-route', manufacturer: 'm-maker', unit: 'm-unit', inventory_item_id: 'm-stock', pack_size: 'm-pack', selling_price: 'm-price', gst_percent: 'm-gst', hsn_code: 'm-hsn' };
        Object.keys(map).forEach(function (k) { var el = document.getElementById(map[k]); if (el) { el.value = values && values[k] != null ? values[k] : ''; } });
        document.getElementById('m-active').checked = values ? !!values.is_active : true;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    document.querySelectorAll('[data-med-open]').forEach(function (b) {
        b.addEventListener('click', function () { open(b.dataset.medOpen, b.dataset.action, b.dataset.values ? JSON.parse(b.dataset.values) : null); });
    });
    @if ($errors->any() && old('_medicine_form'))
    document.addEventListener('DOMContentLoaded', function () { bootstrap.Modal.getOrCreateInstance(modalEl).show(); });
    @endif
})();
</script>
@endpush
