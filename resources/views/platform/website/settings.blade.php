@extends('layouts.app')
@section('title', __('Website'))
@section('subtitle', __('Branding, contact details and wording of the company website.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Website') }}</li>@endsection

@section('content')
@include('platform.website._nav')
@php($v = fn ($key, $name) => old($name, $s[$key] ?? ''))
<form method="post" action="{{ route('platform.website.settings.save') }}">
    @csrf @method('PUT')
    <div class="card mb-3"><div class="card-header fw-semibold">{{ __('Branding') }}</div><div class="card-body row g-3">
        <p class="text-muted small mb-0">{{ __('The name, colours and icon here are used by the whole website: header, footer, browser tab icon and page titles. YOUR BRAND is a temporary name.') }}</p>
        <div class="col-md-6"><label class="form-label" for="brand_name">{{ __('Brand name') }}</label><input id="brand_name" name="brand_name" class="form-control @error('brand_name') is-invalid @enderror" value="{{ $v('brand.name', 'brand_name') }}" required maxlength="60">@error('brand_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label class="form-label" for="brand_tagline">{{ __('Tagline') }}</label><input id="brand_tagline" name="brand_tagline" class="form-control" value="{{ $v('brand.tagline', 'brand_tagline') }}" maxlength="200"></div>
        <div class="col-md-3"><label class="form-label" for="brand_color">{{ __('Primary colour') }}</label><input id="brand_color" type="color" name="brand_color" class="form-control form-control-color w-100" value="{{ $v('brand.color', 'brand_color') }}"></div>
        <div class="col-md-3"><label class="form-label" for="brand_accent">{{ __('Accent colour') }}</label><input id="brand_accent" type="color" name="brand_accent" class="form-control form-control-color w-100" value="{{ $v('brand.accent', 'brand_accent') }}"></div>
        <div class="col-md-3"><label class="form-label" for="brand_glyph">{{ __('Logo icon') }}</label><select id="brand_glyph" name="brand_glyph" class="form-select">@foreach ($glyphs as $k => $l)<option value="{{ $k }}" @selected($v('brand.glyph', 'brand_glyph') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">{{ __('Preview') }}</label><div><img src="{{ route('marketing.icon') }}" width="44" height="44" alt=""> <strong class="ms-2 align-middle">{{ \App\Marketing\Site::name() }}</strong></div></div>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold">{{ __('Contact details shown on the website') }}</div><div class="card-body row g-3">
        <p class="text-muted small mb-0">{{ __('Blank values are not shown. A WhatsApp number (with country code) turns on the WhatsApp button on the Contact page.') }}</p>
        <div class="col-md-4"><label class="form-label" for="contact_email">{{ __('Public email') }}</label><input id="contact_email" type="email" name="contact_email" class="form-control @error('contact_email') is-invalid @enderror" value="{{ $v('contact.email', 'contact_email') }}">@error('contact_email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="contact_phone">{{ __('Phone') }}</label><input id="contact_phone" name="contact_phone" class="form-control" value="{{ $v('contact.phone', 'contact_phone') }}"></div>
        <div class="col-md-4"><label class="form-label" for="contact_whatsapp">{{ __('WhatsApp number') }}</label><input id="contact_whatsapp" name="contact_whatsapp" class="form-control @error('contact_whatsapp') is-invalid @enderror" placeholder="+91 …" value="{{ $v('contact.whatsapp', 'contact_whatsapp') }}">@error('contact_whatsapp')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-8"><label class="form-label" for="contact_address">{{ __('Address') }}</label><input id="contact_address" name="contact_address" class="form-control" value="{{ $v('contact.address', 'contact_address') }}"></div>
        <div class="col-md-4"><label class="form-label" for="contact_hours">{{ __('Hours') }}</label><input id="contact_hours" name="contact_hours" class="form-control" value="{{ $v('contact.hours', 'contact_hours') }}"></div>
        <div class="col-md-6"><label class="form-label" for="contact_notify_email">{{ __('Send new enquiries to this email') }}</label><input id="contact_notify_email" type="email" name="contact_notify_email" class="form-control @error('contact_notify_email') is-invalid @enderror" value="{{ $v('contact.notify_email', 'contact_notify_email') }}"><div class="form-text">{{ __('Enquiries are always saved here too, whether or not an email is sent.') }}</div>@error('contact_notify_email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label class="form-label" for="company_legal_name">{{ __('Company legal name (footer)') }}</label><input id="company_legal_name" name="company_legal_name" class="form-control" value="{{ $v('company.legal_name', 'company_legal_name') }}"></div>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold">{{ __('About page') }}</div><div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label" for="about_vision">{{ __('Vision') }}</label><textarea id="about_vision" name="about_vision" rows="3" class="form-control">{{ $v('about.vision', 'about_vision') }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="about_mission">{{ __('Mission') }}</label><textarea id="about_mission" name="about_mission" rows="3" class="form-control">{{ $v('about.mission', 'about_mission') }}</textarea></div>
    </div></div>

    <div class="card mb-3"><div class="card-header fw-semibold">{{ __('Privacy Policy and Terms') }}</div><div class="card-body row g-3">
        <div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('These are editable starter texts with [placeholders]. They have not been reviewed by a lawyer. Complete and review them before relying on them. Start a line with "## " for a heading; a blank line starts a new paragraph.') }}</div>
        <div class="col-12"><label class="form-label" for="legal_privacy">{{ __('Privacy Policy') }}</label><textarea id="legal_privacy" name="legal_privacy" rows="10" class="form-control font-monospace small">{{ $v('legal.privacy', 'legal_privacy') }}</textarea></div>
        <div class="col-12"><label class="form-label" for="legal_terms">{{ __('Terms and Conditions') }}</label><textarea id="legal_terms" name="legal_terms" rows="10" class="form-control font-monospace small">{{ $v('legal.terms', 'legal_terms') }}</textarea></div>
    </div></div>
    <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save website settings') }}</button>
</form>
@endsection
