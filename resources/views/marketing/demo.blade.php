@extends('marketing.layout')
@section('title', 'Request a Demo')
@section('description', 'Request a demonstration of the Clinic Management Platform for your clinic.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Request a demo', 'eyebrow' => 'Request a demo', 'heading' => 'See it with <em>your clinic</em> in mind.', 'lead' => 'Tell us about your clinic and we will arrange a walkthrough of the platform.'])
<section class="section"><div class="wrap two-col" style="grid-template-columns:minmax(0,1.2fr) minmax(0,.8fr)">
    <div class="form-card">
        @include('marketing.partials.flash')
        <form method="post" action="{{ route('marketing.demo.store') }}" data-once novalidate>
            @csrf
            <div class="form-grid">
                @include('marketing.partials.field', ['name' => 'name', 'label' => 'Your name', 'required' => true, 'auto' => 'name'])
                @include('marketing.partials.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'auto' => 'email'])
                @include('marketing.partials.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'required' => true, 'auto' => 'tel'])
                @include('marketing.partials.field', ['name' => 'organization', 'label' => 'Clinic or organisation', 'required' => true, 'auto' => 'organization'])
                @include('marketing.partials.field', ['name' => 'product', 'label' => 'Product', 'type' => 'select', 'required' => true, 'options' => $products->pluck('name', 'name')->all(), 'default' => optional($products->firstWhere('slug', request('product')) ?? $products->first())->name])
                @include('marketing.partials.field', ['name' => 'branches', 'label' => 'Number of branches', 'type' => 'number', 'min' => 1])
                @include('marketing.partials.field', ['name' => 'message', 'label' => 'Anything we should know?', 'type' => 'textarea', 'wide' => true])
            </div>
            <div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>
            <div class="form-actions"><button type="submit" class="btn btn-primary btn-lg">Request demo</button></div>
        </form>
    </div>
    <div><p class="eyebrow">What to expect</p>
        <ol class="aside-list"><li><strong>We review your request</strong><span>Your details are saved and read by our team.</span></li><li><strong>We contact you</strong><span>To agree a time that suits you.</span></li><li><strong>A walkthrough of the platform</strong><span>Shaped around your clinic, your branches and your team.</span></li></ol></div>
</div></section>
@endsection
