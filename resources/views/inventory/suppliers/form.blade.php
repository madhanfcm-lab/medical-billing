@extends('layouts.app')
@php $editing = $supplier->exists; @endphp
@section('title', $editing ? 'Edit supplier' : 'New supplier')
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.suppliers.index') }}">{{ __('Suppliers') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('inventory.suppliers.update', $supplier) : route('inventory.suppliers.store') }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-8">@include('partials.field', ['name' => 'name', 'label' => __('Supplier name'), 'value' => $supplier->name, 'required' => true, 'maxlength' => 150])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'gstin', 'label' => __('GSTIN'), 'value' => $supplier->gstin, 'maxlength' => 20, 'msg' => 'A GSTIN has 15 letters and numbers.'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'contact_person', 'label' => __('Contact person'), 'value' => $supplier->contact_person, 'maxlength' => 100])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'value' => $supplier->phone, 'maxlength' => 20])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'value' => $supplier->email, 'maxlength' => 150])</div>
        <div class="col-12">@include('partials.field', ['name' => 'address', 'label' => __('Address'), 'value' => $supplier->address, 'maxlength' => 255])</div>
        <div class="col-12">@include('partials.field', ['name' => 'notes', 'label' => __('Notes'), 'value' => $supplier->notes, 'maxlength' => 500])</div>
        <div class="col-12">@include('partials.active-switch', ['model' => $supplier])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('inventory.suppliers.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary">{{ $editing ? __('Save changes') : __('Add supplier') }}</button>
    </div>
</form>
@endsection
