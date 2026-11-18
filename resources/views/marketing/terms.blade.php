@extends('marketing.layout')
@section('title', 'Terms and Conditions')
@section('description', 'The terms for using the '.config('product.name').' website and service.')
@php
    $entity = config('product.legal_name') ?: null;
    $email = config('product.contact_email') ?: null;
    $juris = config('product.jurisdiction') ?: null;
@endphp
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'Legal', 'heading' => 'Terms and Conditions'])
<section class="section"><div class="wrap narrow prose">
    @include('marketing.partials.legal-notice')
    <h2>1. About these terms</h2>
    <p>These terms apply to your use of this website and of {{ config('product.name') }}, provided by @if ($entity){{ $entity }}@else<span class="ph">[legal entity name: to be configured]</span>@endif.</p>
    <h2>2. The service</h2>
    <p>{{ config('product.name') }} is clinic management software. It is not a hospital management system and does not replace professional medical, legal or accounting judgement. <span class="ph">[Describe the service scope as contracted. To be completed.]</span></p>
    <h2>3. Accounts and access</h2>
    <p><span class="ph">[Who may hold an account, responsibility for credentials and for the staff a clinic invites. To be completed.]</span></p>
    <h2>4. Fees and payment</h2>
    <p><span class="ph">[Subscription fees, billing cycle, taxes and refunds. To be completed.]</span></p>
    <h2>5. Clinic data</h2>
    <p><span class="ph">[Ownership of, responsibility for and export of data entered by clinics. To be completed.]</span></p>
    <h2>6. Acceptable use</h2>
    <p><span class="ph">[Prohibited uses. To be completed.]</span></p>
    <h2>7. Liability</h2>
    <p><span class="ph">[Limits of liability and warranties. To be completed and reviewed.]</span></p>
    <h2>8. Termination</h2>
    <p><span class="ph">[Cancellation and suspension. To be completed.]</span></p>
    <h2>9. Governing law and disputes</h2>
    <p>@if ($juris){{ $juris }}@else<span class="ph">[jurisdiction: to be configured]</span>@endif</p>
    <h2>10. Contact</h2>
    <p>@if ($email)<a href="mailto:{{ $email }}">{{ $email }}</a>@else<span class="ph">[contact e-mail: to be configured]</span>@endif</p>
</div></section>
@endsection
