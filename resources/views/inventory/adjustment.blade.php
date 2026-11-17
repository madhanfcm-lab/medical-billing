@extends('layouts.app')
@section('title', __('Adjust stock'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Inventory') }}</li><li class="breadcrumb-item active">{{ __('Adjust stock') }}</li>@endsection

@section('content')
@include('inventory.partials.errors')
@php $chosenItem = old('item_id', request('item')); @endphp
<form method="POST" action="{{ route('inventory.adjustments.store') }}" id="inventoryAdjustForm" class="card" style="max-width:860px" novalidate data-loading-form>
    @csrf
    <div class="card-body row g-3">
        <div class="col-12"><div class="alert alert-info py-2 small mb-0"><i class="bi bi-info-circle me-1"></i>{{ __('Adjustments change stock at') }} <strong>{{ $branch?->name }}</strong>{{ __('. Every one is kept in the history with your name and the reason; nothing is ever overwritten.') }}</div></div>
        <div class="col-md-6">
            <label for="type" class="form-label">{{ __('What happened') }} <span class="text-danger">*</span></label>
            <select name="type" id="type" class="form-select @error('type') is-invalid @enderror" required>
                <option value="">{{ __('Select…') }}</option>
                @foreach ($types as $t)<option value="{{ $t->value }}" data-dir="{{ $t->direction() }}" @selected(old('type', request('type')) === $t->value)>{{ $t->label() }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('type') ?: 'Choose what happened.' }}</div>
        </div>
        <div class="col-md-6">
            <label for="item_id" class="form-label">{{ __('Item') }} <span class="text-danger">*</span></label>
            <select name="item_id" id="item_id" class="form-select @error('item_id') is-invalid @enderror" required>
                <option value="">{{ __('Select item…') }}</option>
                @foreach ($items as $it)
                    <option value="{{ $it->id }}" data-unit="{{ $it->unit }}" data-cost="{{ $it->cost_price }}" data-batch="{{ $it->track_batches ? 1 : 0 }}" data-expiry="{{ $it->track_expiry ? 1 : 0 }}" @selected((string) $chosenItem === (string) $it->id)>{{ $it->name }} ({{ $it->sku }})</option>
                @endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('item_id') ?: 'Choose the item.' }}</div>
        </div>
        <div class="col-md-4">
            <label for="quantity" class="form-label">{{ __('Quantity') }} <span class="text-danger">*</span></label>
            <div class="input-group"><input type="number" step="0.001" min="0.001" max="999999.999" name="quantity" id="quantity" value="{{ old('quantity') }}" class="form-control @error('quantity') is-invalid @enderror" required><span class="input-group-text inventory-adj-unit"></span></div>
            <div class="invalid-feedback d-block">{{ $errors->first('quantity') }}</div>
        </div>
        <div class="col-md-4">@include('partials.field', ['name' => 'date', 'label' => __('Date'), 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])</div>
        <div class="col-md-4 inventory-adj-in d-none">
            <label for="unit_cost" class="form-label">{{ __('Cost per unit (₹)') }}</label>
            <input type="number" step="0.01" min="0" max="9999999.99" name="unit_cost" id="unit_cost" value="{{ old('unit_cost') }}" class="form-control @error('unit_cost') is-invalid @enderror">
            <div class="invalid-feedback">{{ $errors->first('unit_cost') }}</div>
            <div class="form-text">{!! __('Leave blank to use the item\'s usual cost.') !!}</div>
        </div>
        <div class="col-md-6 inventory-adj-in inventory-adj-batch d-none">@include('partials.field', ['name' => 'batch_no', 'label' => __('Batch number'), 'maxlength' => 60])</div>
        <div class="col-md-6 inventory-adj-in inventory-adj-expiry d-none">@include('partials.field', ['name' => 'expiry_date', 'label' => __('Expiry date'), 'type' => 'date'])</div>
        <div class="col-12 inventory-adj-out d-none">
            <label for="batch_id" class="form-label">{{ __('Take from batch (optional)') }}</label>
            <select name="batch_id" id="batch_id" class="form-select">
                <option value="">{{ __('Earliest expiry first') }}</option>
                @foreach ($batches as $b)<option value="{{ $b->id }}" data-item="{{ $b->item_id }}" @selected((string) old('batch_id') === (string) $b->id)>{{ __(':v1:v2 · :v3 left', ['v1' => $b->batch_no ?? 'No batch no.', 'v2' => $b->expiry_date ? ' · exp '.format_date($b->expiry_date) : '', 'v3' => \App\Support\InventoryQty::show($b->quantity)]) }}</option>@endforeach
            </select>
        </div>
        <div class="col-12">@include('partials.field', ['name' => 'reason', 'label' => __('Reason'), 'required' => true, 'maxlength' => 255, 'placeholder' => __('e.g. Box dropped, monthly stock count, opening stock'), 'msg' => 'A reason is required for every adjustment.'])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('inventory.movements.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary">{{ __('Record adjustment') }}</button>
    </div>
</form>
@endsection
