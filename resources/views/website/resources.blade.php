@extends('website.layout')
@section('title', 'Patient Resources | '.$clinic.', '.$site->area())
@section('description', 'Information for patients of '.$clinic.': your first visit, preparing for an appointment, rescheduling, payment and answers to common questions.')
@section('content')
@include('website.partials.page-hero', ['current' => 'Patient Resources', 'heading' => __('Patient resources'), 'lead' => 'Everything you may want to know before and after your visit.'])
<h2 class="sr-only">{{ __('Patient information') }}</h2>
<section class="section"><div class="wrap">
    <div class="resources">
        <div class="res"><h3><i class="bi bi-person-plus"></i>{{ __('Your first visit') }}</h3><p>{{ __('Your dentist will listen to your concern, examine your teeth and gums, and may recommend an X-ray. They will explain what they find, the options and the cost before any treatment begins.') }}</p></div>
        <div class="res"><h3><i class="bi bi-clipboard2-check"></i>{{ __('Preparing for your appointment') }}</h3><ul><li>{{ __('Bring any previous dental X-rays or treatment records.') }}</li><li>{{ __('Note the medicines you take and any allergies or medical conditions.') }}</li><li>{{ __('Write down your questions and when the problem started.') }}</li><li>{{ __('Brush your teeth before you come.') }}</li></ul></div>
        <div class="res"><h3><i class="bi bi-calendar2-week"></i>{{ __('Booking and rescheduling') }}</h3><p>{{ __('Send an appointment request on this website and we will call you to agree a time. A request is not a confirmed booking until we have spoken to you. To change or cancel, please call us:v1 as early as you can.', ['v1' => $phone ? ' on '.$phone : '']) }}</p></div>
        <div class="res"><h3><i class="bi bi-heart-pulse"></i>{{ __('After treatment') }}</h3><p>{{ __('Your dentist will explain aftercare for your treatment. If you have severe pain, swelling or bleeding that does not stop, please call the clinic straight away.') }}</p></div>
        @if ($site->setting('site_payment_info'))<div class="res"><h3><i class="bi bi-wallet2"></i>{{ __('Payment') }}</h3>@foreach (preg_split('/\R{2,}/', trim($site->setting('site_payment_info'))) as $p)<p>{{ $p }}</p>@endforeach</div>@endif
        <div class="res"><h3><i class="bi bi-shield-lock"></i>{{ __('Your privacy') }}</h3><p>{{ __('We use your details only to arrange and provide your care.') }} <a href="{{ route('site.privacy') }}">{{ __('Read how we handle them') }}</a>.</p></div>
    </div>
</div></section>
@if ($site->articles()->isNotEmpty())<section class="section ivory"><div class="wrap"><div class="head-row"><div class="head"><h2>{{ __('Dental health articles') }}</h2></div><a href="{{ route('site.blog') }}" class="btn btn-line">{{ __('All articles') }}</a></div><div class="posts">@foreach ($site->articles(3) as $a)<article class="post"><div class="body"><h3>{{ $a->title }}</h3><p>{{ $a->excerpt }}</p><a class="more" href="{{ route('site.article', $a->slug) }}">{{ __('Read article') }} <i class="bi bi-arrow-right"></i></a></div></article>@endforeach</div></div></section>@endif
@include('website.partials.faq', ['tone' => $site->articles()->isNotEmpty() ? '' : 'ivory'])
@include('website.partials.enquiry-section')
@endsection
