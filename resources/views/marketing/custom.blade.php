@extends('marketing.layout')
@section('title', $page->title)
@section('description', \Illuminate\Support\Str::limit(strip_tags(\App\Marketing\Content::legalHtml($page->t('body'))), 160))
@section('content')
@include('marketing.partials.head', ['crumb' => $page->title, 'heading' => e($page->title)])
<section class="section"><div class="wrap narrow legal">{!! \App\Marketing\Content::legalHtml($page->t('body')) !!}</div></section>
@endsection
