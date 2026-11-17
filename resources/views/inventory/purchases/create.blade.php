@extends('layouts.app')
@section('title', __('New purchase'))
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.purchases.index') }}">{{ __('Purchases') }}</a></li>
    <li class="breadcrumb-item active">{{ __('New') }}</li>
@endsection

@section('content')
@include('inventory.partials.errors')
<form method="POST" action="{{ route('inventory.purchases.store') }}" novalidate data-loading-form>
    @csrf
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label" for="supplier_id">{{ __('Supplier') }} <span class="text-danger">*</span></label>
            <select name="supplier_id" id="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                <option value="">{{ __('Select supplier…') }}</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected((string) old('supplier_id') === (string) $s->id)>{{ $s->name }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('supplier_id') ?: 'Choose the supplier.' }}</div>
            @can('suppliers.manage')<div class="form-text"><a href="{{ route('inventory.suppliers.create') }}">{{ __('Add a supplier') }}</a></div>@endcan
        </div>
        <div class="col-md-3">@include('partials.field', ['name' => 'purchase_date', 'label' => __('Purchase date'), 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'supplier_invoice_no', 'label' => __('Supplier invoice no.'), 'maxlength' => 60])</div>
        <div class="col-md-2"><label class="form-label">{{ __('Received into') }}</label><div class="form-control-plaintext fw-semibold">{{ $branch?->name }}</div></div>
    </div></div>

    <div class="card mb-3">
        <div class="card-header">{{ __('Items bought') }}</div>
        <div class="card-body">@include('inventory.partials.lines', ['items' => $items, 'cost' => true, 'lot' => true])</div>
    </div>

    <div class="card mb-3"><div class="card-body row g-3 align-items-end">
        <div class="col-md-3">@include('partials.field', ['name' => 'tax_amount', 'label' => __('Tax (GST) charged (₹)'), 'type' => 'number', 'value' => '0', 'help' => __('Kept on the purchase; stock is valued before tax.')])</div>
        <div class="col-md-5">@include('partials.field', ['name' => 'notes', 'label' => __('Notes'), 'maxlength' => 500])</div>
        <div class="col-md-4 text-md-end">
            <div class="text-muted small">{{ __('Items subtotal') }} <strong id="inventorySubtotal">₹0.00</strong></div>
            <div class="fs-5">{{ __('Total') }} <strong id="inventoryGrand">₹0.00</strong></div>
        </div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="receive_now" id="receive_now" value="1" @checked(old('receive_now', true))>
                <label class="form-check-label" for="receive_now">{{ __('The goods have arrived: add them to stock now') }}</label>
            </div>
            <div class="form-text">{{ __('Leave it unticked to save the order and mark it received later.') }}</div>
        </div>
    </div></div>

    <div class="d-flex justify-content-between">
        <a href="{{ route('inventory.purchases.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save purchase') }}</button>
    </div>
</form>
@endsection
@push('scripts')<script>$('#tax_amount').attr({ min: 0, step: '0.01' });</script>@endpush
