@extends('layouts.app')
@section('title', __('Website'))
@section('subtitle', __('What your public website says. Branches and doctors are edited on their own screens.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Website') }}</li>@endsection

@section('content')
@include('website-admin._tabs')
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('website.content.update') }}" enctype="multipart/form-data" novalidate data-loading-form>
    @csrf @method('PUT')
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card mb-4"><div class="card-header">{{ __('The top of the home page') }}</div><div class="card-body row g-3">
                <div class="col-12">@include('partials.field', ['name' => 'site_name', 'label' => __('Website name'), 'value' => $values['site_name'], 'maxlength' => 150, 'placeholder' => setting('hospital_name'), 'help' => __('The name your public website shows. Blank uses the clinic name from Settings. It does not change invoices, receipts or reports.')])</div>
                <div class="col-md-6">@include('partials.field', ['name' => 'site_location', 'label' => __('Where you are'), 'value' => $values['site_location'], 'maxlength' => 80, 'placeholder' => $defaults['location'], 'help' => __('Town and city, shown above the headline.')])</div>
                <div class="col-12">@include('partials.field', ['name' => 'site_tagline', 'label' => __('Headline'), 'value' => $values['site_tagline'], 'maxlength' => 120, 'placeholder' => $defaults['tagline'], 'help' => __('Blank uses the standard headline.')])</div>
                <div class="col-12">@include('partials.field', ['name' => 'site_intro', 'label' => __('Sentence under it'), 'value' => $values['site_intro'], 'maxlength' => 300, 'placeholder' => $defaults['intro']])</div>
                <div class="col-12">
                    <label for="site_about" class="form-label">{{ __('About the clinic (“our story”)') }}</label>
                    <textarea name="site_about" id="site_about" rows="6" maxlength="3000" class="form-control" placeholder="{{ __('Who you are, how you work, what patients can expect. Leave a blank line between paragraphs.') }}">{{ old('site_about', $values['site_about']) }}</textarea>
                    <div class="form-text">{{ __('Write only what is true. Blank uses short, general wording.') }}</div>
                </div>
                <div class="col-md-4">@include('partials.field', ['name' => 'site_established', 'label' => __('Year opened'), 'type' => 'number', 'value' => $values['site_established'], 'help' => __('Shown only if filled.')])</div>
            </div></div>

            <div class="card"><div class="card-header">{{ __('Contact and links') }}</div><div class="card-body row g-3">
                <div class="col-md-6">@include('partials.field', ['name' => 'site_public_phone', 'label' => __('Main phone number'), 'value' => $values['site_public_phone'], 'maxlength' => 20, 'help' => __('Blank uses the first branch\'s phone.')])</div>
                <div class="col-md-6">@include('partials.field', ['name' => 'site_whatsapp', 'label' => __('WhatsApp number'), 'value' => $values['site_whatsapp'], 'maxlength' => 20, 'help' => __('Digits with country code, e.g. 919597815229.')])</div>
                <div class="col-12">@include('partials.field', ['name' => 'site_public_email', 'label' => __('Public e-mail'), 'type' => 'email', 'value' => $values['site_public_email'], 'help' => __('Shown only if filled.')])</div>
                <div class="col-12">@include('partials.field', ['name' => 'site_review_url', 'label' => __('Google review link'), 'value' => $values['site_review_url'], 'maxlength' => 500, 'help' => __('In Google Business Profile choose “Ask for reviews” and paste that link. Blank links to your Google Maps listing.')])</div>
                <div class="col-md-4">@include('partials.field', ['name' => 'site_instagram', 'label' => __('Instagram'), 'value' => $values['site_instagram'], 'maxlength' => 300, 'placeholder' => __('https://instagram.com/…')])</div>
                <div class="col-md-4">@include('partials.field', ['name' => 'site_facebook', 'label' => __('Facebook'), 'value' => $values['site_facebook'], 'maxlength' => 300, 'placeholder' => __('https://facebook.com/…')])</div>
                <div class="col-md-4">@include('partials.field', ['name' => 'site_youtube', 'label' => __('YouTube'), 'value' => $values['site_youtube'], 'maxlength' => 300, 'placeholder' => __('https://youtube.com/…')])</div>
            </div></div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-4"><div class="card-header">{{ __('Pictures on the home page') }}</div><div class="card-body d-grid gap-4">
                @include('settings._image-field', ['field' => 'hero_image', 'remove' => 'remove_hero_image', 'title' => __('Top of the home page'), 'url' => $heroUrl, 'box' => '110px', 'boxWidth' => '170px', 'accept' => 'image/png,image/jpeg,image/webp',
                    'help' => __('The large photo beside the headline (a square or slightly tall photo of your team or clinic suits it). Up to 8 MB; resized automatically. Without one, the headline simply takes the full width.')])
                @include('settings._image-field', ['field' => 'about_image', 'remove' => 'remove_about_image', 'title' => __('About us picture'), 'url' => $aboutUrl, 'box' => '110px', 'boxWidth' => '170px', 'accept' => 'image/png,image/jpeg,image/webp',
                    'help' => __('Shown beside "About us" on the home page and the About page. Without one, the first photo in your gallery is used.')])
            </div></div>
            <div class="card mb-4"><div class="card-header">{{ __('Technology and payment (shown on the website)') }}</div><div class="card-body row g-3">
                <div class="col-12"><label for="site_technology" class="form-label">{{ __('Technology, equipment and hygiene') }}</label>
                    <textarea name="site_technology" id="site_technology" rows="5" maxlength="3000" class="form-control" placeholder="{{ __('Only what you really have, e.g. digital X-ray, how instruments are sterilised. Blank line between paragraphs.') }}">{{ old('site_technology', $values['site_technology']) }}</textarea>
                    <div class="form-text">{{ __('Shown on the Technology & Facilities page, together with each branch\'s facilities list. Nothing is shown if blank.') }}</div></div>
                <div class="col-md-6">@include('partials.field', ['name' => 'site_patients_treated', 'label' => __('Patients treated so far'), 'type' => 'number', 'value' => $values['site_patients_treated'], 'help' => __('Only if you know the real number. Shown on the home page as "N+ patients". Blank shows nothing.')])</div>
                <div class="col-md-6 d-flex align-items-end"><div class="form-check form-switch mb-2"><input type="hidden" name="site_insurance" value="0"><input class="form-check-input" type="checkbox" role="switch" name="site_insurance" id="site_insurance" value="1" @checked(old('site_insurance', $values['site_insurance']) === '1' || old('site_insurance', $values['site_insurance']) === 1)><label class="form-check-label" for="site_insurance">{{ __('We accept health insurance') }}<div class="form-text mt-0">{!! __('Adds "Insurance accepted" to the payment strip.') !!}</div></label></div></div>
                <div class="col-12"><label for="site_payment_info" class="form-label">{{ __('Payment and insurance') }}</label>
                    <textarea name="site_payment_info" id="site_payment_info" rows="3" maxlength="1500" class="form-control" placeholder="{{ __('e.g. cash, UPI and cards accepted; instalments for braces and implants.') }}">{{ old('site_payment_info', $values['site_payment_info']) }}</textarea>
                    <div class="form-text">{{ __('Shown on Patient Resources only if filled. Write only what is true.') }}</div></div>
            </div></div>
            <div class="card mb-4"><div class="card-header">{{ __('Google rating and reviews') }}</div><div class="card-body row g-3">
                <div class="col-12">@include('partials.field', ['name' => 'site_google_place_id', 'label' => __('Google Place ID'), 'value' => $values['site_google_place_id'], 'maxlength' => 200, 'placeholder' => __('ChIJ…'), 'help' => __('Find it by searching your clinic on Google\'s Place ID Finder. With it (and the API key in the server settings) the rating and reviews are read from Google by themselves.')])</div>
                @if ($google)<div class="col-12 small text-muted">{{ __('Last read: :v1, :v2 stars from :v3 reviews.', ['v1' => \Carbon\Carbon::parse($google['fetched_at'])->timezone(config('app.timezone'))->format('d-m-Y H:i'), 'v2' => $google['rating'] ?? '–', 'v3' => $google['count'] ?? '–']) }}</div>@endif
                <div class="col-12">@if ($googleReady && $values['site_google_place_id'])<button class="btn btn-outline-primary btn-sm" form="google-sync-form"><i class="bi bi-arrow-repeat me-1"></i>{{ __('Read from Google now') }}</button>@else<span class="small text-muted">{{ __('Save the Place ID:v1, then a “Read from Google” button appears.', ['v1' => $googleReady ? '' : ' and add GOOGLE_PLACES_API_KEY to the server .env']) }}</span>@endif</div>
            </div></div>
            <div class="card mb-4"><div class="card-header">{{ __('Typed rating (only if you do not use Google sync)') }}</div><div class="card-body row g-3">
                <div class="col-12 small text-muted">{{ __('Look at your rating on Google and copy it exactly.') }} <strong>{{ __('Leave both blank') }}</strong> {{ __('to show no rating: nothing is invented.') }}</div>
                <div class="col-6">@include('partials.field', ['name' => 'site_rating_value', 'label' => __('Rating (out of 5)'), 'type' => 'number', 'value' => $values['site_rating_value']])</div>
                <div class="col-6">@include('partials.field', ['name' => 'site_rating_count', 'label' => __('Number of reviews'), 'type' => 'number', 'value' => $values['site_rating_count']])</div>
            </div></div>
            <div class="card"><div class="card-header">{{ __('Search engines') }}</div><div class="card-body row g-3">
                <div class="col-12">@include('partials.field', ['name' => 'site_seo_title', 'label' => __('Home page title'), 'value' => $values['site_seo_title'], 'maxlength' => 70, 'help' => __('Up to 60 characters is shown in Google. Example: Physiotherapy Clinic in Pune | Your Clinic Name. Blank builds one automatically.')])</div>
                <div class="col-12">@include('partials.field', ['name' => 'site_seo_description', 'label' => __('Home page description'), 'value' => $values['site_seo_description'], 'maxlength' => 170, 'help' => __('One or two sentences, about 150 characters.')])</div>
                <div class="col-md-6">@include('partials.field', ['name' => 'site_google_verification', 'label' => __('Search Console code'), 'value' => $values['site_google_verification'], 'help' => __('The content="…" value of Google Search Console\'s HTML tag.')])</div>
                <div class="col-md-6">@include('partials.field', ['name' => 'site_ga4_id', 'label' => __('Google Analytics ID'), 'value' => $values['site_ga4_id'], 'placeholder' => __('G-XXXXXXXXXX'), 'help' => __('Optional. Our own Visitors page needs no cookies or setup.')])</div>
            </div></div>
        </div>
    </div>
    <div class="mt-4 text-end"><button class="btn btn-primary px-4">{{ __('Save') }}</button></div>
</form>
<form id="google-sync-form" method="POST" action="{{ route('website.google-sync') }}">@csrf</form>
@endsection
@push('scripts')<script>$('#site_rating_value').attr({ min: 1, max: 5, step: '0.1' });</script>@endpush
