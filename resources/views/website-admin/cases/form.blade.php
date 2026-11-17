@extends('layouts.app')
@php $editing = $case->exists; @endphp
@section('title', $editing ? 'Edit smile' : 'Add a smile')
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item"><a href="{{ route('website.cases.index') }}">{{ __('Smiles') }}</a></li><li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('website.cases.update', $case) : route('website.cases.store') }}" class="card" style="max-width:820px" enctype="multipart/form-data" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-7">@include('partials.field', ['name' => 'title', 'label' => __('Title'), 'value' => $case->title, 'required' => true, 'maxlength' => 120, 'placeholder' => __('e.g. Smile design with zirconia crowns')])</div>
        <div class="col-md-5">@include('partials.field', ['name' => 'treatment', 'label' => __('Treatment'), 'value' => $case->treatment, 'maxlength' => 120])</div>
        <div class="col-12">@include('partials.field', ['name' => 'note', 'label' => __('Short note (optional)'), 'value' => $case->note, 'maxlength' => 200, 'help' => __('e.g. “Treatment took 3 visits”. Write only what is true. Results vary between patients.')])</div>
        <div class="col-md-6">@include('settings._image-field', ['field' => 'before', 'remove' => 'x', 'noRemove' => true, 'title' => __('Before photo'), 'url' => \App\Support\SiteImages::url($case->before_path), 'box' => '90px', 'boxWidth' => '140px', 'accept' => 'image/png,image/jpeg,image/webp', 'help' => __('Same angle and lighting as the after photo.')])</div>
        <div class="col-md-6">@include('settings._image-field', ['field' => 'after', 'remove' => 'x', 'noRemove' => true, 'title' => __('After photo'), 'url' => \App\Support\SiteImages::url($case->after_path), 'box' => '90px', 'boxWidth' => '140px', 'accept' => 'image/png,image/jpeg,image/webp'])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'sort_order', 'label' => __('Order'), 'type' => 'number', 'value' => $case->sort_order ?? 0])</div>
        <div class="col-12"><div class="form-check"><input type="hidden" name="consent_given" value="0"><input class="form-check-input @error('consent_given') is-invalid @enderror" type="checkbox" name="consent_given" id="consent_given" value="1" @checked(old('consent_given', $case->consent_given))><label class="form-check-label" for="consent_given">{!! __('I have this patient\'s') !!} <strong>{{ __('written consent') }}</strong> {{ __('to show these photos on the website.') }}</label><div class="invalid-feedback">{{ $errors->first('consent_given') }}</div></div></div>
        <div class="col-12">@include('partials.active-switch', ['model' => $case])</div>
    </div>
    <div class="card-footer d-flex justify-content-between"><a href="{{ route('website.cases.index') }}" class="btn btn-light">{{ __('Cancel') }}</a><button class="btn btn-primary px-4">{{ $editing ? __('Save changes') : __('Add smile') }}</button></div>
</form>
@endsection
