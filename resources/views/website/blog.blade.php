@extends('website.layout')
@section('title', 'Dental health blog | '.$clinic)
@section('description', 'Dental care advice from '.$clinic.' in '.$site->text('location').': what to do about toothache, braces, implants and keeping your family\'s teeth healthy.')
@section('content')
@include('website.partials.page-hero', ['current' => 'Blog', 'heading' => __('Dental health advice'), 'lead' => 'Plain answers to questions patients ask us.'])
<h2 class="sr-only">{{ __('Articles') }}</h2>
<section class="section sage"><div class="wrap">
    @if ($articles->isEmpty())<p class="notice" style="max-width:640px;margin-inline:auto;text-align:center">{{ __('Our dental health articles are being written by our dentists. Please check back soon, or') }} <a href="{{ route('site.contact') }}#enquiry">{{ __('ask us a question') }}</a>.</p>@endif
    <div class="posts">
        @foreach ($articles as $a)@include('website.partials.post-card', ['a' => $a])@endforeach
    </div>
</div></section>
@include('website.partials.band')
@endsection
