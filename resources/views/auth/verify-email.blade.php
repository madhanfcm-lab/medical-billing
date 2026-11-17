@extends('layouts.guest')
@section('title', 'Confirm your e-mail')

@section('content')
<h1 class="h4 fw-bold mb-1">Confirm your e-mail</h1>
<p class="text-muted mb-4">We sent a link to <strong>{{ auth()->user()->email }}</strong>. Open it to start using your clinic. It can take a minute to arrive; check spam too.</p>
@if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
<form method="POST" action="{{ route('verification.send') }}" class="mb-3">@csrf<button class="btn btn-primary w-100">Send the link again</button></form>
<form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-link w-100 text-muted">Sign out</button></form>
@endsection
