@extends('layouts.app')
@php $editing = $treatment->exists; @endphp
@section('title', $editing ? 'Edit treatment' : 'New treatment')
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">Website</a></li><li class="breadcrumb-item"><a href="{{ route('website.treatments.index') }}">Treatments</a></li><li class="breadcrumb-item active">{{ $editing ? 'Edit' : 'New' }}</li>@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('website.treatments.update', $treatment) : route('website.treatments.store') }}" class="card" style="max-width:860px" enctype="multipart/form-data" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-8">@include('partials.field', ['name' => 'title', 'label' => 'Treatment name', 'value' => $treatment->title, 'required' => true, 'maxlength' => 120, 'placeholder' => 'e.g. Root canal treatment'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'tag', 'label' => 'Small label', 'value' => $treatment->tag, 'maxlength' => 40, 'placeholder' => 'e.g. Pain relief', 'help' => 'Optional.'])</div>
        <div class="col-12">@include('partials.field', ['name' => 'summary', 'label' => 'Short description', 'value' => $treatment->summary, 'required' => true, 'maxlength' => 300, 'help' => 'One or two sentences, shown on the card.'])</div>
        <div class="col-12">
            <label for="body" class="form-label">Full description</label>
            <textarea name="body" id="body" rows="6" maxlength="6000" class="form-control">{{ old('body', $treatment->body) }}</textarea>
            <div class="form-text">Shown on the treatment's own page. Leave a blank line between paragraphs. Describe what the treatment is and what to expect; avoid promises you cannot keep.</div>
        </div>
        <div class="col-12">
            <label for="benefits_text" class="form-label">Key points</label>
            <textarea name="benefits_text" id="benefits_text" rows="4" maxlength="1500" class="form-control" placeholder="One point per line">{{ old('benefits_text', collect($treatment->benefits ?? [])->implode("\n")) }}</textarea>
        </div>
        <div class="col-md-4"><label for="category" class="form-label">Group</label>
            <select name="category" id="category" class="form-select"><option value="">None</option>@foreach (\App\Models\WebsiteTreatment::CATEGORIES as $cat)<option value="{{ $cat }}" @selected(old('category', $treatment->category) === $cat)>{{ $cat }}</option>@endforeach</select>
            <div class="form-text">Used to filter the treatments page and group the menu.</div></div>
        <div class="col-md-5">@include('partials.field', ['name' => 'slug', 'label' => 'Web address', 'value' => $treatment->slug, 'maxlength' => 80, 'help' => 'Made from the name if left blank.'])</div>
        <div class="col-md-4"><label for="icon" class="form-label">Icon</label>
            <select name="icon" id="icon" class="form-select">@foreach ($icons as $class => $label)<option value="{{ $class }}" @selected(old('icon', $treatment->icon) === $class)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-3">@include('partials.field', ['name' => 'sort_order', 'label' => 'Order', 'type' => 'number', 'value' => $treatment->sort_order ?? 0])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_title', 'label' => 'Google title (optional)', 'value' => $treatment->seo_title, 'maxlength' => 70, 'help' => 'Blank makes “Treatment in Town | Clinic”.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_description', 'label' => 'Google description (optional)', 'value' => $treatment->seo_description, 'maxlength' => 170, 'help' => 'Blank uses the short description.'])</div>
        <div class="col-12">
            @include('settings._image-field', ['field' => 'image', 'remove' => 'remove_image', 'title' => 'Photo', 'url' => \App\Support\SiteImages::url($treatment->image_path), 'box' => '84px', 'boxWidth' => '140px', 'accept' => 'image/png,image/jpeg,image/webp',
                'help' => 'A real photo of this treatment at your clinic is best. Up to 8 MB; resized automatically.'])
        </div>
        <div class="col-12">@include('partials.active-switch', ['model' => $treatment])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('website.treatments.index') }}" class="btn btn-light">Cancel</a>
        <button class="btn btn-primary px-4">{{ $editing ? 'Save changes' : 'Add treatment' }}</button>
    </div>
</form>
@endsection
