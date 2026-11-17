@extends('layouts.app')
@php $editing = $treatment->exists; @endphp
@section('title', $editing ? 'Edit treatment' : 'New treatment')
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item"><a href="{{ route('website.treatments.index') }}">{{ __('Treatments') }}</a></li><li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('website.treatments.update', $treatment) : route('website.treatments.store') }}" class="card" style="max-width:860px" enctype="multipart/form-data" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-8">@include('partials.field', ['name' => 'title', 'label' => __('Treatment name'), 'value' => $treatment->title, 'required' => true, 'maxlength' => 120, 'placeholder' => __('e.g. Root canal treatment')])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'tag', 'label' => __('Small label'), 'value' => $treatment->tag, 'maxlength' => 40, 'placeholder' => __('e.g. Pain relief'), 'help' => __('Optional.')])</div>
        <div class="col-12">@include('partials.field', ['name' => 'summary', 'label' => __('Short description'), 'value' => $treatment->summary, 'required' => true, 'maxlength' => 300, 'help' => __('One or two sentences, shown on the card.')])</div>
        <div class="col-12">
            <label for="body" class="form-label">{{ __('Full description') }}</label>
            <textarea name="body" id="body" rows="6" maxlength="6000" class="form-control">{{ old('body', $treatment->body) }}</textarea>
            <div class="form-text">{!! __('Shown on the treatment\'s own page. Leave a blank line between paragraphs. Describe what the treatment is and what to expect; avoid promises you cannot keep.') !!}</div>
        </div>
        <div class="col-12">
            <label for="benefits_text" class="form-label">{{ __('Key points') }}</label>
            <textarea name="benefits_text" id="benefits_text" rows="4" maxlength="1500" class="form-control" placeholder="{{ __('One point per line') }}">{{ old('benefits_text', collect($treatment->benefits ?? [])->implode("\n")) }}</textarea>
        </div>
        <div class="col-md-4"><label for="category" class="form-label">{{ __('Group') }}</label>
            <select name="category" id="category" class="form-select"><option value="">{{ __('None') }}</option>@foreach (\App\Models\WebsiteTreatment::CATEGORIES as $cat)<option value="{{ $cat }}" @selected(old('category', $treatment->category) === $cat)>{{ $cat }}</option>@endforeach</select>
            <div class="form-text">{{ __('Used to filter the treatments page and group the menu.') }}</div></div>
        <div class="col-md-5">@include('partials.field', ['name' => 'slug', 'label' => __('Web address'), 'value' => $treatment->slug, 'maxlength' => 80, 'help' => __('Made from the name if left blank.')])</div>
        <div class="col-md-4"><label for="icon" class="form-label">{{ __('Icon') }}</label>
            <select name="icon" id="icon" class="form-select">@foreach ($icons as $class => $label)<option value="{{ $class }}" @selected(old('icon', $treatment->icon) === $class)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-3">@include('partials.field', ['name' => 'sort_order', 'label' => __('Order'), 'type' => 'number', 'value' => $treatment->sort_order ?? 0])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_title', 'label' => __('Google title (optional)'), 'value' => $treatment->seo_title, 'maxlength' => 70, 'help' => __('Blank makes “Treatment in Town | Clinic”.')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_description', 'label' => __('Google description (optional)'), 'value' => $treatment->seo_description, 'maxlength' => 170, 'help' => __('Blank uses the short description.')])</div>
        <div class="col-12">
            @include('settings._image-field', ['field' => 'image', 'remove' => 'remove_image', 'title' => __('Photo'), 'url' => \App\Support\SiteImages::url($treatment->image_path), 'box' => '84px', 'boxWidth' => '140px', 'accept' => 'image/png,image/jpeg,image/webp',
                'help' => __('A real photo of this treatment at your clinic is best. Up to 8 MB; resized automatically.')])
        </div>
        <div class="col-12">@include('partials.active-switch', ['model' => $treatment])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('website.treatments.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary px-4">{{ $editing ? __('Save changes') : __('Add treatment') }}</button>
    </div>
</form>
@endsection
