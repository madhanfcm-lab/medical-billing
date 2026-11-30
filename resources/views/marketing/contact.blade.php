@extends('marketing.layout')
@section('title', 'Contact')
@section('description', 'Contact our team: general questions, sales and support.')
@section('content')
@php $contact = \App\Marketing\Site::contact(); $wa = \App\Marketing\Site::whatsappUrl('Hello, I would like to know more about your clinic software.'); @endphp
@include('marketing.partials.head', ['crumb' => 'Contact', 'eyebrow' => 'Contact', 'heading' => 'Talk to the <em>team.</em>', 'lead' => 'Ask a question or speak to sales. Every message is saved and reviewed by our team.'])
<section class="section"><div class="wrap two-col" style="grid-template-columns:minmax(0,1.2fr) minmax(0,.8fr)">
    <div class="form-card">
        @include('marketing.partials.flash')
        <form method="post" action="{{ route('marketing.contact.store') }}" data-once novalidate>
            @csrf
            <div class="form-grid">
                @include('marketing.partials.field', ['name' => 'name', 'label' => 'Your name', 'required' => true, 'auto' => 'name'])
                @include('marketing.partials.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'auto' => 'email'])
                @include('marketing.partials.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'auto' => 'tel'])
                @include('marketing.partials.field', ['name' => 'organization', 'label' => 'Clinic or organisation', 'auto' => 'organization'])
                @include('marketing.partials.field', ['name' => 'topic', 'label' => 'I want to', 'type' => 'select', 'options' => ['general' => 'Ask a general question', 'sales' => 'Talk to sales'], 'default' => request('topic') === 'sales' ? 'sales' : 'general'])
                @include('marketing.partials.field', ['name' => 'subject', 'label' => 'Subject', 'required' => true])
                @include('marketing.partials.field', ['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'wide' => true])
            </div>
            <div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>
            <div class="form-actions"><button type="submit" class="btn btn-primary btn-lg">Send message</button>@if ($wa)<a class="btn btn-wa btn-lg" href="{{ $wa }}" target="_blank" rel="noopener noreferrer">Chat on WhatsApp</a>@endif</div>
        </form>
    </div>
    <aside>
        <p class="eyebrow">Contact details</p>
        @if ($contact)
            <ul class="contact-list">@foreach ($contact as $label => $value)<li><strong>{{ $label }}</strong><br>@if ($label === 'Email')<a href="mailto:{{ $value }}">{{ $value }}</a>@elseif ($label === 'Phone')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}">{{ $value }}</a>@else{{ $value }}@endif</li>@endforeach</ul>
        @else
            <p class="muted">Use the form and we will reply by email.</p>
        @endif
        <hr style="border:0;border-top:1px solid var(--line);margin:2rem 0">
        <p class="muted">Prefer a walkthrough of the software? <a href="{{ route('marketing.demo') }}">Request a demo</a>.</p>
    </aside>
</div></section>
@endsection
