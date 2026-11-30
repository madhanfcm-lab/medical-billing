@extends('marketing.layout')
@section('title', $heading)
@section('description', $heading.' of the website.')
@section('content')
@include('marketing.partials.head', ['crumb' => $heading, 'eyebrow' => 'Legal', 'heading' => e($heading)])
<section class="section"><div class="wrap narrow legal">
    <div class="notice" role="note"><strong>Draft for review. Not legal advice.</strong> This is an editable starter text with placeholders in [brackets]. It has not been reviewed by a lawyer. The company must confirm its legal details and have it reviewed before relying on it.</div>
    {!! $body !!}
</div></section>
@endsection
