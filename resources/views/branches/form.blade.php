@extends('layouts.app')
@php $editing = $branch->exists; @endphp
@section('title', $editing ? 'Edit branch' : 'New branch')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('branches.index') }}">{{ __('Branches') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('branches.update', $branch) : route('branches.store') }}" class="card" style="max-width:760px" enctype="multipart/form-data" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-8">@include('partials.field', ['name' => 'name', 'label' => __('Branch name'), 'value' => $branch->name, 'required' => true, 'maxlength' => 120, 'placeholder' => __('e.g. Velammal Nagar')])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'code', 'label' => __('Short code'), 'value' => $branch->code, 'required' => true, 'maxlength' => 12, 'placeholder' => __('VEL')])</div>
        <div class="col-12">
            <label for="address" class="form-label">{{ __('Address') }}</label>
            <textarea name="address" id="address" rows="2" maxlength="500" class="form-control @error('address') is-invalid @enderror">{{ old('address', $branch->address) }}</textarea>
            <div class="form-text">{!! __('Printed on this branch\'s bills and receipts. Leave blank to use the hospital address from Settings.') !!}</div>
        </div>
        <div class="col-md-6">@include('partials.field', ['name' => 'phone', 'label' => __('Phone'), 'value' => $branch->phone, 'maxlength' => 20])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'email', 'label' => __('E-mail'), 'type' => 'email', 'value' => $branch->email, 'maxlength' => 150])</div>
        <div class="col-12"><hr class="my-1"><div class="fw-semibold"><i class="bi bi-globe2 me-1"></i>{{ __('On the website') }}</div><div class="text-muted small">{!! __('Shown on the public website\'s Locations section and Contact page.') !!}</div></div>
        <div class="col-12"><div class="form-check form-switch">
            <input type="hidden" name="show_on_website" value="0">
            <input class="form-check-input" type="checkbox" role="switch" name="show_on_website" id="show_on_website" value="1" @checked(old('show_on_website', $branch->show_on_website ?? true))>
            <label class="form-check-label" for="show_on_website">{{ __('Show this branch on the website') }}</label>
        </div></div>
        <div class="col-md-6">@include('partials.field', ['name' => 'landmark', 'label' => __('Landmark'), 'value' => $branch->landmark, 'maxlength' => 200, 'placeholder' => __('e.g. Opposite Bharat Petroleum')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'whatsapp', 'label' => __('WhatsApp number'), 'value' => $branch->whatsapp, 'maxlength' => 20, 'help' => __('Digits with country code, e.g. 919597815229. Blank uses the phone above.')])</div>
        <div class="col-12">@include('partials.field', ['name' => 'maps_url', 'label' => __('Google Maps link'), 'value' => $branch->maps_url, 'maxlength' => 500, 'help' => __('Open your clinic in Google Maps, press Share, copy the link. Used for the Directions button.')])</div>
        <div class="col-12"><hr class="my-1"><div class="fw-semibold">{{ __('Google search (the page for this branch)') }}</div></div>
        <div class="col-12">
            <label for="about" class="form-label">{{ __('About this branch') }}</label>
            <textarea name="about" id="about" rows="3" maxlength="2000" class="form-control" placeholder="{{ __('Where it is, what it offers, how to find it. Leave a blank line between paragraphs.') }}">{{ old('about', $branch->about) }}</textarea>
        </div>
        <div class="col-12">@include('partials.field', ['name' => 'areas', 'label' => __('Areas patients come from'), 'value' => $branch->areas, 'maxlength' => 300, 'placeholder' => __('Kundrathur, Porur, Pammal, Chrompet'), 'help' => __('Comma separated. Helps people in those areas find this branch.')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'latitude', 'label' => __('Latitude'), 'value' => $branch->latitude, 'help' => __('In Google Maps, right-click the clinic and click the numbers to copy them (first number).')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'longitude', 'label' => __('Longitude'), 'value' => $branch->longitude, 'help' => __('The second number.')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_title', 'label' => __('Google title (optional)'), 'value' => $branch->seo_title, 'maxlength' => 70])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_description', 'label' => __('Google description (optional)'), 'value' => $branch->seo_description, 'maxlength' => 170])</div>
        <div class="col-md-6">
            <label for="hours_text" class="form-label">{{ __('Opening hours') }}</label>
            <textarea name="hours_text" id="hours_text" rows="3" class="form-control @error('hours_text') is-invalid @enderror" placeholder="Monday – Saturday | 9:30 AM – 9:00 PM&#10;Sunday | 10:00 AM – 2:00 PM">{{ old('hours_text', collect($branch->hours ?? [])->map(fn ($h) => trim($h['days'].' | '.$h['time'], ' |'))->implode("\n")) }}</textarea>
            <div class="form-text">{{ __('One line per row: days, then | , then the time.') }}</div>
        </div>
        <div class="col-md-6">
            <label for="facilities_text" class="form-label">{{ __('Facilities') }}</label>
            <textarea name="facilities_text" id="facilities_text" rows="3" class="form-control @error('facilities_text') is-invalid @enderror" placeholder="Digital X-ray&#10;Children's chamber">{{ old('facilities_text', collect($branch->facilities ?? [])->implode("\n")) }}</textarea>
            <div class="form-text">{{ __('One per line. Only list what this branch really has.') }}</div>
        </div>
        <div class="col-12">
            @include('settings._image-field', ['field' => 'photo', 'remove' => 'remove_photo', 'title' => __('Photo of this branch'), 'url' => \App\Support\SiteImages::url($branch->photo_path), 'box' => '84px', 'boxWidth' => '150px', 'accept' => 'image/png,image/jpeg,image/webp',
                'help' => __('The front of the clinic works well. Up to 6 MB; resized automatically.')])
        </div>
        <div class="col-12"><hr class="my-1"></div>
        <div class="col-12">
            <div class="form-check form-switch">
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input @error('is_active') is-invalid @enderror" type="checkbox" role="switch" name="is_active" id="is_active" value="1" @checked(old('is_active', $branch->is_active))>
                <label class="form-check-label" for="is_active">{{ __('Active (staff can work in it)') }}</label>
                <div class="invalid-feedback d-block">{{ $errors->first('is_active') }}</div>
            </div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('branches.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary">{{ $editing ? __('Save changes') : __('Add branch') }}</button>
    </div>
</form>
@endsection
