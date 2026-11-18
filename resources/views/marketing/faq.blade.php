@extends('marketing.layout')
@section('title', 'FAQ')
@section('description', 'Answers about what the product covers: specialties, branches, patient portal, GST, EMI, API and data separation.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'FAQ', 'heading' => 'Frequently asked questions'])
<section class="section"><div class="wrap narrow">
    <div class="faq">
        @foreach ($faq as $item)
            <details><summary>{{ $item['q'] }}</summary><p>{{ $item['a'] }}</p></details>
        @endforeach
    </div>
    <p class="center">Something else? <a href="{{ route('marketing.contact') }}">Contact us</a> or <a href="{{ route('marketing.demo') }}">book a demo</a>.</p>
</div></section>
@endsection
