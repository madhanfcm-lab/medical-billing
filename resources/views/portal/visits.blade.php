@extends('portal.layout')
@section('title', 'Visits & treatment')
@section('content')
<h1 class="portal-h">Visits &amp; treatment</h1>
<p class="portal-sub">Every visit to the clinic, newest first.</p>
@forelse ($visits as $v)
    <a class="prow big" href="{{ route('portal.visit', $v->id) }}"><div><b>{{ format_date($v->visit_date) }}</b><span>{{ $v->doctor->name ?? '' }}</span>
        @if ($v->chief_complaint)<span>Reason: {{ \Illuminate\Support\Str::limit($v->chief_complaint, 90) }}</span>@endif
        @if ($v->treatment_given)<span>Treatment: {{ \Illuminate\Support\Str::limit($v->treatment_given, 90) }}</span>@endif</div><i class="bi bi-chevron-right"></i></a>
@empty<p class="portal-empty">No visits recorded yet.</p>@endforelse
<div style="margin-top:20px">{{ $visits->links() }}</div>
@endsection
