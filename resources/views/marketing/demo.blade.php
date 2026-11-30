@extends('marketing.layout')
@section('title', 'Request a Demo')
@section('description', 'Request a demonstration of the Clinic Management Platform for your clinic.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Request a demo', 'eyebrow' => 'Request a demo', 'heading' => e($page->t('heading')), 'lead' => $page->t('intro')])
<section class="section"><div class="wrap two-col" style="grid-template-columns:minmax(0,1.2fr) minmax(0,.8fr)">
    <div class="form-card">
        @include('marketing.partials.flash')
        <form method="post" action="{{ route('marketing.demo.store') }}" data-once novalidate>
            @csrf
            <div class="form-grid">
                @include('marketing.partials.field', ['name' => 'name', 'label' => 'Contact person', 'required' => true, 'auto' => 'name'])
                @include('marketing.partials.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'auto' => 'email'])
                @include('marketing.partials.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'required' => true, 'auto' => 'tel'])
                @include('marketing.partials.field', ['name' => 'organization', 'label' => 'Clinic name', 'required' => true, 'auto' => 'organization'])
                @include('marketing.partials.field', ['name' => 'clinic_type', 'label' => 'Clinic type', 'type' => 'select', 'required' => true, 'options' => ['' => 'Choose…'] + array_combine(\App\Http\Requests\Marketing\EnquiryRequest::CLINIC_TYPES, \App\Http\Requests\Marketing\EnquiryRequest::CLINIC_TYPES)])
                @include('marketing.partials.field', ['name' => 'doctors', 'label' => 'Number of doctors', 'type' => 'number', 'required' => true, 'min' => 1])
                @include('marketing.partials.field', ['name' => 'branches', 'label' => 'Number of branches', 'type' => 'number', 'required' => true, 'min' => 1])
                @include('marketing.partials.field', ['name' => 'message', 'label' => 'Your requirements', 'type' => 'textarea', 'wide' => true])
            </div>
            <div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>
            <div class="form-actions"><button type="submit" class="btn btn-primary btn-lg">Request demo</button></div>
        </form>
    </div>
    <div><p class="eyebrow">What to expect</p>
        <ol class="aside-list">@foreach ($page->lines('expect') as $line)<li><strong>{{ $line }}</strong></li>@endforeach</ol>
    </div></section>
@endsection
