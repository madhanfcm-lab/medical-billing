@extends('layouts.app')
@section('title', __('New stock transfer'))
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.transfers.index') }}">{{ __('Transfers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('New') }}</li>
@endsection

@section('content')
@include('inventory.partials.errors')
@if ($branches->count() < 2)
    <div class="card"><div class="card-body">@include('partials.empty', ['icon' => 'bi-buildings', 'text' => __('Transfers need at least two branches that you can work in.')])</div></div>
@else
<form method="POST" action="{{ route('inventory.transfers.store') }}" novalidate data-loading-form>
    @csrf
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-3">
            <label class="form-label" for="from_branch_id">{{ __('From branch') }} <span class="text-danger">*</span></label>
            <select name="from_branch_id" id="from_branch_id" class="form-select @error('from_branch_id') is-invalid @enderror" required>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected((string) old('from_branch_id', $from) === (string) $b->id)>{{ $b->name }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('from_branch_id') }}</div>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="to_branch_id">{{ __('To branch') }} <span class="text-danger">*</span></label>
            <select name="to_branch_id" id="to_branch_id" class="form-select @error('to_branch_id') is-invalid @enderror" required>
                <option value="">{{ __('Select…') }}</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected((string) old('to_branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('to_branch_id') ?: 'Choose the receiving branch.' }}</div>
        </div>
        <div class="col-md-3">@include('partials.field', ['name' => 'transfer_date', 'label' => __('Date'), 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'notes', 'label' => __('Notes'), 'maxlength' => 500])</div>
    </div></div>
    <div class="card mb-3">
        <div class="card-header">{{ __('Items to send') }}</div>
        <div class="card-body">
            @include('inventory.partials.lines', ['items' => $items])
            <div class="form-text mt-2">{{ __('The stock leaves the sending branch and arrives at the other in one step, at the cost it was held at. Expired batches are not sent.') }}</div>
        </div>
    </div>
    <div class="d-flex justify-content-between">
        <a href="{{ route('inventory.transfers.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary"><i class="bi bi-arrow-left-right me-1"></i>{{ __('Transfer stock') }}</button>
    </div>
</form>
@endif
@endsection
