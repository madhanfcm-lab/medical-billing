@extends('marketing.layout')
@section('title', 'Privacy Policy')
@section('description', 'How '.config('product.name').' handles personal information collected through this website.')
@php
    $entity = config('product.legal_name') ?: null;
    $email = config('product.contact_email') ?: null;
    $juris = config('product.jurisdiction') ?: null;
@endphp
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'Legal', 'heading' => 'Privacy Policy'])
<section class="section"><div class="wrap narrow prose">
    @include('marketing.partials.legal-notice')
    <h2>1. Who we are</h2>
    <p>This website is operated by @if ($entity){{ $entity }}@else<span class="ph">[legal entity name: to be configured]</span>@endif ("we", "us"), the provider of {{ config('product.name') }}.</p>
    <h2>2. Information we collect on this website</h2>
    <p>When you use the Book a Demo form we collect the details you enter: your name, clinic name, e-mail address, and optionally your phone number, specialty, number of branches and a message. The website also uses a small browser setting to remember your light or dark display choice and a session cookie needed for the form to work.</p>
    <h2>3. How we use it</h2>
    <p>We use demo request details to respond to your request and to arrange the demo.</p>
    <h2>4. Information entered by clinics into the product</h2>
    <p><span class="ph">[Describe the roles of the clinic and of us regarding patient and business data entered into the product, and the terms that apply. To be completed and reviewed.]</span></p>
    <h2>5. Sharing</h2>
    <p><span class="ph">[List the service providers who process information for us, for example hosting and e-mail delivery. To be completed.]</span></p>
    <h2>6. Retention</h2>
    <p><span class="ph">[State how long demo requests and other information are kept. To be completed.]</span></p>
    <h2>7. Your choices</h2>
    <p>You can ask us to correct or delete the details you sent through the demo form by contacting us.</p>
    <h2>8. Governing law</h2>
    <p>@if ($juris){{ $juris }}@else<span class="ph">[jurisdiction: to be configured]</span>@endif</p>
    <h2>9. Contact</h2>
    <p>@if ($email)<a href="mailto:{{ $email }}">{{ $email }}</a>@else<span class="ph">[contact e-mail: to be configured]</span>@endif</p>
    <h2>10. Changes</h2>
    <p>We may update this policy. <span class="ph">[Describe how changes are communicated. To be completed.]</span></p>
</div></section>
@endsection
