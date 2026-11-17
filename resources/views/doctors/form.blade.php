@extends('layouts.app')
@php $editing = $doctor->exists; @endphp
@section('title', $editing ? 'Edit doctor' : 'New doctor')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('doctors.index') }}">Doctors</a></li>
    <li class="breadcrumb-item active">{{ $editing ? 'Edit' : 'New' }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('doctors.update', $doctor) : route('doctors.store') }}" class="card" style="max-width:760px" enctype="multipart/form-data" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-6">@include('partials.field', ['name' => 'name', 'label' => 'Doctor name', 'value' => $doctor->name, 'required' => true, 'maxlength' => 150])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'specialization', 'label' => 'Specialization', 'value' => $doctor->specialization, 'maxlength' => 150, 'placeholder' => 'e.g. Orthodontist'])</div>
        <div class="col-md-6">@include('partials.select', ['name' => 'department_id', 'label' => 'Department', 'options' => $departments->pluck('name', 'id'), 'value' => $doctor->department_id, 'placeholder' => '— None —'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'phone', 'label' => 'Phone', 'value' => $doctor->phone, 'maxlength' => 10, 'pattern' => '[6-9][0-9]{9}', 'msg' => 'Enter a valid 10-digit mobile number.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'consultation_fee', 'label' => 'Consultation fee (₹)', 'type' => 'number', 'value' => $doctor->consultation_fee ?? 0, 'required' => true, 'msg' => 'Enter a fee of 0 or more.'])</div>
        <div class="col-md-6">
            @include('partials.select', ['name' => 'user_id', 'label' => 'Linked login (optional)', 'options' => $doctorUsers->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.$u->email]), 'value' => $doctor->user_id, 'placeholder' => '— Not linked —'])
            <div class="form-text">Link a user with the Doctor role so they only see their own patients.</div>
        </div>
        <div class="col-12">@include('partials.active-switch', ['model' => $doctor])</div>

        <div class="col-12"><hr class="my-1"><div class="fw-semibold"><i class="bi bi-globe2 me-1"></i>On the website</div><div class="text-muted small">Shown on the public website's Doctors page. Only fill in what is true.</div></div>
        <div class="col-12"><div class="form-check form-switch">
            <input type="hidden" name="show_on_website" value="0">
            <input class="form-check-input" type="checkbox" role="switch" name="show_on_website" id="show_on_website" value="1" @checked(old('show_on_website', $doctor->show_on_website))>
            <label class="form-check-label" for="show_on_website">Show this doctor on the website</label>
        </div></div>
        <div class="col-md-8">@include('partials.field', ['name' => 'qualifications', 'label' => 'Qualifications', 'value' => $doctor->qualifications, 'maxlength' => 200, 'placeholder' => 'e.g. BDS, MDS (Endodontics)'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'languages', 'label' => 'Languages spoken', 'value' => $doctor->languages, 'maxlength' => 120, 'placeholder' => 'Tamil, English', 'help' => 'Comma separated. Shown on the website.'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'experience_years', 'label' => 'Years of experience', 'type' => 'number', 'value' => $doctor->experience_years])</div>
        <div class="col-12">
            <label for="bio" class="form-label">About the doctor</label>
            <textarea name="bio" id="bio" rows="4" maxlength="1500" class="form-control @error('bio') is-invalid @enderror" placeholder="A few lines in the doctor's own words: training, special interests, what patients can expect.">{{ old('bio', $doctor->bio) }}</textarea>
            <div class="invalid-feedback">{{ $errors->first('bio') }}</div>
        </div>
        <div class="col-md-8">
            @include('settings._image-field', ['field' => 'photo', 'remove' => 'remove_photo', 'title' => 'Photo', 'url' => \App\Support\SiteImages::url($doctor->photo_path), 'box' => '84px', 'accept' => 'image/png,image/jpeg,image/webp',
                'help' => 'A clear head-and-shoulders photo, up to 6 MB. It is resized automatically.'])
        </div>
        <div class="col-md-4">@include('partials.field', ['name' => 'website_order', 'label' => 'Order on the page', 'type' => 'number', 'value' => $doctor->website_order ?? 0, 'help' => 'Smaller numbers come first.'])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('doctors.index') }}" class="btn btn-light">Cancel</a>
        <button class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add doctor' }}</button>
    </div>
</form>
@endsection
@push('scripts')<script>$('#consultation_fee').attr({ min: 0, step: '0.01' });</script>@endpush
