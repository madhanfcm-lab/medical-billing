@extends('website.layout')
@section('title', $site->term('blog').' blog | '.$clinic)
@section('description', 'Advice from '.$clinic.$site->inLocation().' on '.$site->term('blog_topics').'.')
@section('content')
@include('website.partials.page-hero', ['current' => 'Blog', 'heading' => $site->term('blog').' advice', 'lead' => 'Plain answers to questions patients ask us.'])
<h2 class="sr-only">{{ __('Articles') }}</h2>
<section class="section sage"><div class="wrap">
    @if ($articles->isEmpty())<p class="notice" style="max-width:640px;margin-inline:auto;text-align:center">{{ __('Our health articles are being written by our :v1. Please check back soon, or', ['v1' => $site->term('practitioners')]) }} <a href="{{ route('site.contact') }}#enquiry">{{ __('ask us a question') }}</a>.</p>@endif
    <div class="posts">
        @foreach ($articles as $a)@include('website.partials.post-card', ['a' => $a])@endforeach
    </div>
</div></section>
@include('website.partials.band')
@endsection
