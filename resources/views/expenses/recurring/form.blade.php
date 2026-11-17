@extends('layouts.app')
@php $editing = $schedule->exists; $locked = $editing && $schedule->generated_count > 0; @endphp
@section('title', $editing ? 'Edit recurring expense' : 'New recurring expense')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">{{ __('Expenses') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('expenses.recurring.index') }}">{{ __('Recurring') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('expenses.recurring.update', $schedule) : route('expenses.recurring.store') }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-12 alert alert-light border mb-0 small"><i class="bi bi-info-circle me-1"></i>{{ __('Creates one expense per period, awaiting approval. The branch is the one you are working in.') }}
            @if ($locked) {{ __('Expenses were already generated, so the start date and frequency can no longer change.') }} @endif</div>
        <div class="col-md-8">@include('partials.field', ['name' => 'title', 'label' => __('Name'), 'value' => $schedule->title, 'required' => true, 'maxlength' => 150, 'placeholder' => __('e.g. Clinic rent'), 'msg' => 'Give the schedule a name.'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'amount', 'label' => __('Amount (₹)'), 'type' => 'number', 'value' => $schedule->amount, 'required' => true, 'msg' => 'Enter the amount.'])</div>
        <div class="col-md-6">
            <label class="form-label" for="expense_category_id">{{ __('Category') }} <span class="text-danger">*</span></label>
            <select name="expense_category_id" id="expense_category_id" class="form-select @error('expense_category_id') is-invalid @enderror" required>
                <option value="">{{ __('Select category…') }}</option>
                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) old('expense_category_id', $schedule->expense_category_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('expense_category_id') ?: 'Select a category.' }}</div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="payment_method">{{ __('Paid by') }} <span class="text-danger">*</span></label>
            <select name="payment_method" id="payment_method" class="form-select" required>
                @foreach ($methods as $v => $l)<option value="{{ $v }}" @selected(old('payment_method', $schedule->payment_method?->value) === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-6">@include('partials.field', ['name' => 'payee', 'label' => __('Supplier / payee'), 'value' => $schedule->payee, 'maxlength' => 150, 'msg' => ''])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'description', 'label' => __('Note'), 'value' => $schedule->description, 'maxlength' => 500, 'msg' => ''])</div>
        <div class="col-md-4">
            <label class="form-label" for="frequency">{{ __('Repeats') }} <span class="text-danger">*</span></label>
            <select name="frequency" id="frequency" class="form-select" required @disabled($locked)>
                @foreach ($frequencies as $v => $l)<option value="{{ $v }}" @selected(old('frequency', $schedule->frequency?->value) === $v)>{{ $l }}</option>@endforeach
            </select>
            @if ($locked)<input type="hidden" name="frequency" value="{{ $schedule->frequency->value }}">@endif
        </div>
        <div class="col-md-4">
            @if ($locked)
                <label class="form-label">{{ __('Start date') }}</label><input class="form-control" value="{{ format_date($schedule->start_date) }}" disabled>
                <input type="hidden" name="start_date" value="{{ $schedule->start_date->format('Y-m-d') }}">
            @else
                @include('partials.field', ['name' => 'start_date', 'label' => __('First due date'), 'type' => 'date', 'value' => $schedule->start_date?->format('Y-m-d'), 'required' => true, 'msg' => 'Enter the first due date.'])
            @endif
        </div>
        <div class="col-md-4">@include('partials.field', ['name' => 'end_date', 'label' => __('Ends on (optional)'), 'type' => 'date', 'value' => $schedule->end_date?->format('Y-m-d'), 'msg' => 'Must not be before the start date.'])</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('expenses.recurring.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <button class="btn btn-primary px-4">{{ $editing ? __('Save changes') : __('Save schedule') }}</button>
    </div>
</form>
@endsection

@push('scripts')
<script>$('#amount').attr({ min: 0.01, step: '0.01' });</script>
@endpush
