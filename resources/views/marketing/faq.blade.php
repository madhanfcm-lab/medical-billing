@extends('marketing.layout')
@section('title', 'FAQ')
@section('description', 'Answers to common questions about our company and the Clinic Management Platform.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'FAQ', 'eyebrow' => 'FAQ', 'heading' => 'Questions, <em>answered.</em>', 'lead' => 'Cannot find what you need? Contact us and we will help.'])
<section class="section"><div class="wrap two-col">
    <div><h2 style="font-size:2rem">Still have a question?</h2><p class="muted">Send us a message and a member of our team will reply.</p><a class="btn btn-primary" href="{{ route('marketing.contact') }}">Ask a question</a></div>
    <div class="faq">@foreach ($faqs as $f)<details><summary>{{ $f->question }}</summary><div class="ans">{{ $f->answer }}</div></details>@endforeach</div>
</div></section>
@endsection
