@extends('layouts.app')
@section('title', 'Stock settings')
@section('breadcrumbs')<li class="breadcrumb-item">Inventory</li><li class="breadcrumb-item active">Settings</li>@endsection

@section('content')
<form method="POST" action="{{ route('inventory.settings.update') }}" class="card" style="max-width:640px" novalidate data-loading-form>
    @csrf @method('PUT')
    <div class="card-body row g-3">
        <div class="col-12">
            <div class="form-check form-switch">
                <input type="hidden" name="allow_negative" value="0">
                <input class="form-check-input" type="checkbox" role="switch" name="allow_negative" id="allow_negative" value="1" @checked(old('allow_negative', $allowNegative))>
                <label class="form-check-label" for="allow_negative">Allow stock to go below zero</label>
            </div>
            <div class="form-text">Off (recommended): usage, transfers and write-offs that need more than is on the shelf are refused. On: they are accepted and the balance goes negative until the stock is received.</div>
        </div>
        <div class="col-md-6">
            @include('partials.field', ['name' => 'expiry_days', 'label' => 'Warn about expiry this many days ahead', 'type' => 'number', 'value' => $days, 'required' => true, 'msg' => 'Enter a number of days from 1 to 365.'])
        </div>
    </div>
    <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary">Save settings</button></div>
</form>
@endsection
@push('scripts')<script>$('#expiry_days').attr({ min: 1, max: 365, step: 1 });</script>@endpush
