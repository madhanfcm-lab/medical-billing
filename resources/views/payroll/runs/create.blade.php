@extends('layouts.app')
@section('title', __('Generate payroll'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('payroll.index') }}">{{ __('Payroll') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Generate') }}</li>
@endsection

@section('content')
@include('payroll.partials.errors')
<form method="POST" action="{{ route('payroll.runs.store') }}" class="card" style="max-width:720px" novalidate data-loading-form>
    @csrf
    <div class="card-body row g-3">
        <div class="col-md-5">
            @include('partials.field', ['name' => 'month', 'label' => __('Salary month'), 'type' => 'month', 'value' => old('month') ? substr(old('month'), 0, 7) : $month->format('Y-m'), 'required' => true, 'msg' => 'Choose the salary month.'])
        </div>
        <div class="col-12">
            <div class="alert alert-light border mb-0 small">
                <i class="bi bi-info-circle me-1"></i>{{ __('A draft is made for every') }} <strong>{{ __('active employee of the branch you are working in') }}</strong> {{ __('who has a salary structure and no payroll for that month yet. Pay is prorated from attendance (leave is paid, absent is not, a half day counts as half, days with no record are paid; days before the joining date are not payable).') }}
                <strong>{{ __('Nothing is paid by generating payroll.') }}</strong> {{ __('You review it, approve it, and then record each payment.') }}
            </div>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('payroll.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary px-4"><i class="bi bi-gear me-1"></i>{{ __('Generate draft payroll') }}</button>
    </div>
</form>
@endsection

@push('scripts')
<script>$('#month').attr('max', todayYmd().slice(0, 7));</script>
@endpush
