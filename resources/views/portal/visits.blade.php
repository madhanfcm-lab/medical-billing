@extends('portal.layout')
@section('title', __('Visits & treatment'))
@section('content')
<h1 class="portal-h">{{ __('Visits & treatment') }}</h1>
<p class="portal-sub">{{ __('Every visit to the clinic, newest first.') }}</p>
@forelse ($visits as $v)
    <a class="prow big" href="{{ route('portal.visit', $v->id) }}"><div><b>{{ format_date($v->visit_date) }}</b><span>{{ $v->doctor->name ?? '' }}</span>
        @if ($v->chief_complaint)<span>{{ __('Reason: :v1', ['v1' => \Illuminate\Support\Str::limit($v->chief_complaint, 90)]) }}</span>@endif
        @if ($v->treatment_given)<span>{{ __('Treatment: :v1', ['v1' => \Illuminate\Support\Str::limit($v->treatment_given, 90)]) }}</span>@endif</div><i class="bi bi-chevron-right"></i></a>
@empty<p class="portal-empty">{{ __('No visits recorded yet.') }}</p>@endforelse
<div style="margin-top:20px">{{ $visits->links() }}</div>
@endsection
