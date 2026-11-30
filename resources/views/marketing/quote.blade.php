@extends('marketing.layout')
@section('title', 'Request a Quotation')
@section('description', 'Ask for a quotation for the Clinic Management Platform.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Pricing / Quotation', 'eyebrow' => 'Pricing', 'heading' => 'Request a <em>quotation.</em>', 'lead' => 'Tell us about your clinic and the number of branches. We will reply with a quotation.'])
<section class="section"><div class="wrap two-col">
    <div class="form-card">
        @include('marketing.partials.flash')
        <form method="post" action="{{ route('marketing.pricing.quote.store') }}" data-once novalidate>
            @csrf
            <div class="form-grid">
                @include('marketing.partials.field', ['name' => 'name', 'label' => 'Your name', 'required' => true, 'auto' => 'name'])
                @include('marketing.partials.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'auto' => 'email'])
                @include('marketing.partials.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'auto' => 'tel'])
                @include('marketing.partials.field', ['name' => 'organization', 'label' => 'Clinic or organisation', 'required' => true, 'auto' => 'organization'])
                @if ($plans->isNotEmpty())
                    @include('marketing.partials.field', ['name' => 'plan', 'label' => 'Plan', 'type' => 'select', 'options' => ['' => 'Not sure yet'] + $plans->pluck('name', 'name')->all(), 'default' => request('plan')])
                @endif
                @include('marketing.partials.field', ['name' => 'branches', 'label' => 'Number of branches', 'type' => 'number', 'min' => 1])
                @include('marketing.partials.field', ['name' => 'message', 'label' => 'Anything we should know?', 'type' => 'textarea', 'wide' => true])
            </div>
            <div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>
            <div class="form-actions"><button type="submit" class="btn btn-primary btn-lg">Request quotation</button></div>
        </form>
    </div>
    <div><p class="eyebrow">What happens next</p>
        <ol class="aside-list"><li><strong>We read your request</strong><span>Your details are saved and reviewed by our team.</span></li><li><strong>We prepare a quotation</strong><span>Based on your clinic type and number of branches.</span></li><li><strong>We get back to you</strong><span>By email or phone, with price, GST and payment terms.</span></li></ol></div>
</div></section>
@endsection
