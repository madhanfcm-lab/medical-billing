@extends('layouts.app')
@php $editing = $category->exists; @endphp
@section('title', $editing ? 'Edit category' : 'New category')
@section('breadcrumbs')
    <li class="breadcrumb-item">{{ __('Inventory') }}</li>
    <li class="breadcrumb-item"><a href="{{ route('inventory.categories.index') }}">{{ __('Categories') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('inventory.categories.update', $category) : route('inventory.categories.store') }}" class="card" style="max-width:640px" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-12">@include('partials.field', ['name' => 'name', 'label' => __('Category name'), 'value' => $category->name, 'required' => true, 'maxlength' => 100])</div>
        <div class="col-12">@include('partials.field', ['name' => 'description', 'label' => __('Description'), 'value' => $category->description, 'maxlength' => 255])</div>
        <div class="col-12">@include('partials.active-switch', ['model' => $category])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('inventory.categories.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary">{{ $editing ? __('Save changes') : __('Add category') }}</button>
    </div>
</form>
@endsection
