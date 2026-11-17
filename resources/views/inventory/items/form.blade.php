@extends('layouts.app')
@php $editing = $item->exists; @endphp
@section('title', $editing ? 'Edit item' : 'New item')
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.items.index') }}">{{ __('Items') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('inventory.items.update', $item) : route('inventory.items.store') }}" class="card" style="max-width:820px" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-4">@include('partials.field', ['name' => 'sku', 'label' => __('Item code (SKU)'), 'value' => $item->sku, 'required' => true, 'maxlength' => 50, 'help' => __('Unique in your clinic, e.g. GLV-M.')])</div>
        <div class="col-md-8">@include('partials.field', ['name' => 'name', 'label' => __('Item name'), 'value' => $item->name, 'required' => true, 'maxlength' => 150])</div>
        <div class="col-md-6">
            <label for="category_id" class="form-label">{{ __('Category') }}</label>
            <select name="category_id" id="category_id" class="form-select @error('category_id') is-invalid @enderror">
                <option value="">{{ __('No category') }}</option>
                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) old('category_id', $item->category_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('category_id') }}</div>
            @can('inventory.manage')<div class="form-text"><a href="{{ route('inventory.categories.create') }}">{{ __('Add a category') }}</a></div>@endcan
        </div>
        <div class="col-md-6">
            <label for="unit" class="form-label">{{ __('Unit') }} <span class="text-danger">*</span></label>
            <input type="text" name="unit" id="unit" list="inventoryUnits" maxlength="20" value="{{ old('unit', $item->unit) }}" class="form-control @error('unit') is-invalid @enderror" required>
            <datalist id="inventoryUnits">@foreach (\App\Models\InventoryItem::UNITS as $u)<option value="{{ $u }}">@endforeach</datalist>
            <div class="invalid-feedback">{{ $errors->first('unit') ?: 'Please enter the unit.' }}</div>
        </div>
        <div class="col-md-6">@include('partials.field', ['name' => 'min_stock', 'label' => __('Minimum stock level'), 'type' => 'number', 'value' => $item->min_stock, 'help' => __('An alert appears when a branch has this much or less. 0 = no alert.')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'cost_price', 'label' => __('Usual cost per unit (₹)'), 'type' => 'number', 'value' => $item->cost_price, 'help' => __('Pre-fills purchases. Stock value uses what you actually paid.')])</div>
        <div class="col-12"><label class="form-label" for="description">{{ __('Notes') }}</label><textarea name="description" id="description" rows="2" maxlength="500" class="form-control">{{ old('description', $item->description) }}</textarea></div>
        <div class="col-12">
            <div class="form-check form-switch">
                <input type="hidden" name="track_batches" value="0">
                <input class="form-check-input" type="checkbox" role="switch" name="track_batches" id="track_batches" value="1" @checked(old('track_batches', $item->track_batches)) @disabled($locked)>
                <label class="form-check-label" for="track_batches">{{ __('Track by batch number') }}</label>
            </div>
            <div class="form-check form-switch mt-1">
                <input type="hidden" name="track_expiry" value="0">
                <input class="form-check-input" type="checkbox" role="switch" name="track_expiry" id="track_expiry" value="1" @checked(old('track_expiry', $item->track_expiry)) @disabled($locked)>
                <label class="form-check-label" for="track_expiry">{{ __('Track expiry dates (alerts, and expired stock is never used)') }}</label>
            </div>
            @if ($locked)
                {{-- disabled checkboxes are not posted: keep the current values --}}
                <input type="hidden" name="track_batches" value="{{ $item->track_batches ? 1 : 0 }}"><input type="hidden" name="track_expiry" value="{{ $item->track_expiry ? 1 : 0 }}">
                <div class="form-text">{{ __('This item already has stock history, so these two settings are fixed.') }}</div>
            @endif
            @error('track_batches')<div class="text-danger small">{{ $message }}</div>@enderror
        </div>
        <div class="col-12">@include('partials.active-switch', ['model' => $item])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ $editing ? route('inventory.items.show', $item) : route('inventory.items.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary">{{ $editing ? __('Save changes') : __('Add item') }}</button>
    </div>
</form>
@endsection
@push('scripts')<script>$('#min_stock').attr({ min: 0, step: '0.001' }); $('#cost_price').attr({ min: 0, step: '0.01' });</script>@endpush
