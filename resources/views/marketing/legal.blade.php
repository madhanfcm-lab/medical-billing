@extends('marketing.layout')
@section('title', $title)
@section('description', $title.' of the website.')
@section('content')
@include('marketing.partials.head', ['crumb' => $heading, 'eyebrow' => 'Legal', 'heading' => $heading])
<section class="section"><div class="wrap narrow legal">
    <div class="notice" role="note"><strong>Draft for review. Not legal advice.</strong> This is an editable starter text with placeholders. It has not been reviewed by a lawyer and must be completed and reviewed before it is relied on.</div>
    {!! $body !!}
</div></section>
@endsection
