@extends('website.layout')
@section('title', 'Privacy | '.$clinic)
@section('description', 'How '.$clinic.' handles the details you send us and the visits to this website.')
@section('robots', 'index, follow')
@section('content')
@include('website.partials.page-hero', ['current' => 'Privacy', 'heading' => 'Privacy', 'lead' => 'What we keep, and why.'])
<section class="section"><div class="wrap"><div class="article"><div class="prose">
    <h2>Appointment requests</h2><p>When you send a request we keep your name, phone number, the e-mail and message if you add them, the treatment and date you ask for, and the time of your request. We use them only to contact you and arrange your visit, and the front-desk team of the branch you chose can see them. We do not sell or share them. Please do not put medical records or payment details in the message box.</p>
    <h2>How long we keep it</h2><p>A request is kept while we are arranging your visit and for as long afterwards as is needed to answer follow-up questions. You can ask us to delete it at any time.</p>
    <h2>Visits to this website</h2><p>We count visits to understand which pages help people. We do not use cookies or advertising trackers for this, and we do not store your full IP address: only a shortened form. Visits by signed-in staff are not counted.</p>
    <h2>Contact</h2><p>To have your enquiry removed, call us{{ $site->phone() ? ' on '.$site->phone() : '' }} or write to {{ $site->setting('site_public_email') ?: 'us at the clinic' }}.</p>
</div></div></div></section>
@endsection
