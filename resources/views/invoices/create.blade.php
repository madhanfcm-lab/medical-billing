@extends('layouts.app')
@section('title', __('New bill'))
@section('subtitle', __('Choose the patient, add what was done, and take payment in the same step.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('invoices.index') }}">{{ __('Bills') }}</a></li>
    <li class="breadcrumb-item active">{{ __('New') }}</li>
@endsection

@section('content')
@include('invoices._form', ['embedded' => false])
@endsection

@push('scripts')
@include('invoices._form-scripts', ['services' => $services, 'modes' => $modes, 'doctors' => $doctors])
@endpush
