@extends('layouts.app')
@section('title', __('Test catalogue'))
@section('subtitle', __('The tests your clinic can request. Linking a test to a billing service gives it a price; an unlinked test can be requested but not billed.'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Investigations') }}</li><li class="breadcrumb-item active">{{ __('Catalogue') }}</li>@endsection
@section('actions')
    <button type="button" class="btn btn-primary" data-inv-open="create"><i class="bi bi-plus-lg me-1"></i>{{ __('Add test') }}</button>
@endsection

@section('content')
@if ($errors->any() && old('_inv_form'))
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<div class="card mb-3"><div class="card-body">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-6"><label class="form-label small" for="q">{{ __('Search') }}</label><input id="q" name="q" value="{{ $q }}" class="form-control" placeholder="{{ __('Test name') }}"></div>
        <div class="col-md-3"><label class="form-label small" for="show">{{ __('Show') }}</label>
            <select id="show" name="show" class="form-select"><option value="active" @selected($show === 'active')>{{ __('In use') }}</option><option value="inactive" @selected($show === 'inactive')>{{ __('Switched off') }}</option><option value="all" @selected($show === 'all')>{{ __('All') }}</option></select></div>
        <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary">{{ __('Filter') }}</button><a href="{{ route('investigations.catalogue.index') }}" class="btn btn-outline-secondary">{{ __('Reset') }}</a></div>
    </form>
</div></div>

<div class="card"><div class="card-body">
    @if ($tests->isEmpty())
        <p class="text-muted mb-0">{{ __('No tests yet. Add the tests your clinic performs or sends out; a doctor can also type a test that is not listed.') }}</p>
    @else
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>{{ __('Test') }}</th><th>{{ __('Type') }}</th><th>{{ __('Billing service') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
            <tbody>
            @foreach ($tests as $t)
                <tr>
                    <td><strong>{{ $t->name }}</strong>@if ($t->preparation)<div class="small text-muted">{{ $t->preparation }}</div>@endif</td>
                    <td class="small">{{ $t->category->label() }}</td>
                    <td class="small">@if ($t->service){{ $t->service->name }} · {{ money($t->service->default_price) }}@if ((float) $t->service->gst_percent > 0) + {{ (float) $t->service->gst_percent }}% GST @endif @else <span class="text-muted">{{ __('Not billable') }}</span>@endif</td>
                    <td><span class="badge bg-{{ $t->is_active ? 'success' : 'secondary' }}">{{ $t->is_active ? __('In use') : __('Switched off') }}</span></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-inv-open="edit" data-action="{{ route('investigations.catalogue.update', $t) }}" data-values="{{ json_encode(['name' => $t->name, 'category' => $t->category->value, 'service_id' => $t->service_id, 'preparation' => $t->preparation, 'is_active' => $t->is_active]) }}">{{ __('Edit') }}</button>
                        <form method="post" action="{{ route('investigations.catalogue.toggle', $t) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $t->is_active ? __('Switch off') : __('Use again') }}</button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        {{ $tests->links() }}
    @endif
</div></div>

<div class="modal fade" id="invModal" tabindex="-1" aria-labelledby="invTitle" aria-hidden="true"><div class="modal-dialog"><form method="post" id="invForm" class="modal-content" novalidate data-loading-form>
    @csrf <input type="hidden" name="_method" value="POST" id="invMethod"><input type="hidden" name="_inv_form" value="1">
    <div class="modal-header"><h2 class="modal-title h5" id="invTitle">{{ __('Add test') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label" for="i-name">{{ __('Name') }} <span class="text-danger">*</span></label><input id="i-name" name="name" class="form-control" maxlength="150" required value="{{ old('name') }}" placeholder="{{ __('e.g. Fasting blood sugar') }}"></div>
        <div class="col-12"><label class="form-label" for="i-cat">{{ __('Type') }} <span class="text-danger">*</span></label><select id="i-cat" name="category" class="form-select" required>@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="i-service">{{ __('Billing service (optional)') }}</label>
            <select id="i-service" name="service_id" class="form-select"><option value="">{{ __('Not billable') }}</option>@foreach ($services as $s)<option value="{{ $s->id }}" @selected((int) old('service_id') === $s->id)>{{ $s->name }} · {{ money($s->default_price) }}</option>@endforeach</select>
            <div class="form-text">{{ __('Pick the service from your price list. Its price, GST and HSN are used when the test is billed. Prices are kept in one place: Services.') }}</div></div>
        <div class="col-12"><label class="form-label" for="i-prep">{{ __('Preparation / instructions (optional)') }}</label><input id="i-prep" name="preparation" class="form-control" maxlength="255" value="{{ old('preparation') }}" placeholder="{{ __('e.g. Fasting for 8 hours') }}"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" id="i-active" value="1" checked><label class="form-check-label" for="i-active">{{ __('In use (doctors can choose it)') }}</label></div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Save test') }}</button></div>
</form></div></div>
@endsection

@push('scripts')
<script>
(function () {
    var modalEl = document.getElementById('invModal'), form = document.getElementById('invForm');
    function open(mode, action, values) {
        form.reset();
        document.getElementById('invMethod').value = mode === 'edit' ? 'PUT' : 'POST';
        form.setAttribute('action', mode === 'edit' ? action : @json(route('investigations.catalogue.store')));
        document.getElementById('invTitle').textContent = mode === 'edit' ? @json(__('Edit test')) : @json(__('Add test'));
        var map = { name: 'i-name', category: 'i-cat', service_id: 'i-service', preparation: 'i-prep' };
        Object.keys(map).forEach(function (k) { var el = document.getElementById(map[k]); if (el) { el.value = values && values[k] != null ? values[k] : ''; } });
        document.getElementById('i-active').checked = values ? !!values.is_active : true;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    document.querySelectorAll('[data-inv-open]').forEach(function (b) {
        b.addEventListener('click', function () { open(b.dataset.invOpen, b.dataset.action, b.dataset.values ? JSON.parse(b.dataset.values) : null); });
    });
    @if ($errors->any() && old('_inv_form'))
    document.addEventListener('DOMContentLoaded', function () { bootstrap.Modal.getOrCreateInstance(modalEl).show(); });
    @endif
})();
</script>
@endpush
