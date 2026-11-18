@extends('marketing.layout')
@section('title', 'Book a Demo')
@section('description', 'Tell us about your clinic and ask for a demo of the product.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'Book a Demo', 'heading' => 'Ask for a demo', 'lead' => 'Tell us a little about your clinic. We will use your details only to get back to you about the demo.'])
<section class="section"><div class="wrap narrow">
    @if (session('demo_sent'))
        <div class="alert alert-ok" role="status" tabindex="-1" id="formStatus"><strong>Thank you, we have your request.</strong> We will get back to you at the e-mail address you gave.</div>
    @else
        @if (session('demo_failed'))
            <div class="alert alert-bad" role="alert" tabindex="-1" id="formStatus"><strong>We could not save your request.</strong> Please try again in a little while @if (config('product.contact_email')) or write to <a href="mailto:{{ config('product.contact_email') }}">{{ config('product.contact_email') }}</a>@endif.</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-bad" role="alert" tabindex="-1" id="formStatus"><strong>Please fix the highlighted fields.</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <form method="post" action="{{ route('marketing.demo.store') }}" class="form card" novalidate>
            @csrf
            <div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="company_website" tabindex="-1" autocomplete="off"></label></div>
            <div class="form-row">
                <div class="field"><label for="name">Your name <span class="req">*</span></label><input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="120" autocomplete="name" @error('name') aria-invalid="true" aria-describedby="name-err" @enderror>@error('name')<p class="err" id="name-err">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="clinic_name">Clinic name <span class="req">*</span></label><input id="clinic_name" name="clinic_name" type="text" value="{{ old('clinic_name') }}" required maxlength="150" autocomplete="organization" @error('clinic_name') aria-invalid="true" aria-describedby="clinic_name-err" @enderror>@error('clinic_name')<p class="err" id="clinic_name-err">{{ $message }}</p>@enderror</div>
            </div>
            <div class="form-row">
                <div class="field"><label for="email">Email <span class="req">*</span></label><input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="190" autocomplete="email" @error('email') aria-invalid="true" aria-describedby="email-err" @enderror>@error('email')<p class="err" id="email-err">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" maxlength="30" autocomplete="tel" @error('phone') aria-invalid="true" aria-describedby="phone-err" @enderror>@error('phone')<p class="err" id="phone-err">{{ $message }}</p>@enderror</div>
            </div>
            <div class="form-row">
                <div class="field"><label for="specialty">Specialty</label>
                    <select id="specialty" name="specialty" @error('specialty') aria-invalid="true" @enderror>
                        <option value="">Select a specialty</option>
                        @foreach ($specialties as $key => $row)<option value="{{ $key }}" @selected(old('specialty') === $key)>{{ $row['label'] }}</option>@endforeach
                    </select>@error('specialty')<p class="err">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="branches">Number of branches</label><input id="branches" name="branches" type="number" min="1" max="500" inputmode="numeric" value="{{ old('branches') }}" @error('branches') aria-invalid="true" aria-describedby="branches-err" @enderror>@error('branches')<p class="err" id="branches-err">{{ $message }}</p>@enderror</div>
            </div>
            <div class="field"><label for="message">Anything you would like us to know</label><textarea id="message" name="message" rows="5" maxlength="2000" @error('message') aria-invalid="true" aria-describedby="message-err" @enderror>{{ old('message') }}</textarea>@error('message')<p class="err" id="message-err">{{ $message }}</p>@enderror</div>
            <button class="btn btn-primary btn-lg" type="submit">Send request</button>
            <p class="fineprint">Fields marked * are required. See our <a href="{{ route('marketing.privacy') }}">Privacy Policy</a>.</p>
        </form>
    @endif
</div></section>
@endsection
