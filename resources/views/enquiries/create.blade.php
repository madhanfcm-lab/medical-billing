@extends(request()->boolean('modal') ? 'layouts.fragment' : 'layouts.app')
@section('title', __('Log an enquiry'))
@section('subtitle', __('Someone rang, messaged or walked in asking about treatment. Save it so nobody is forgotten.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('enquiries.index') }}">{{ __('Enquiries') }}</a></li>
    <li class="breadcrumb-item active">{{ __('New') }}</li>
@endsection

@section('content')
<form method="POST" action="{{ route('enquiries.store') }}" class="card" style="max-width:780px" novalidate data-loading-form>
    @csrf
    <div class="card-body row g-3">
        <div class="col-md-6">@include('partials.field', ['name' => 'name', 'label' => __('Name'), 'required' => true, 'maxlength' => 120])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'phone', 'label' => __('Mobile'), 'required' => true, 'maxlength' => 15, 'pattern' => '[6-9][0-9]{9}', 'msg' => 'Enter a valid 10-digit mobile number.'])</div>
        <div class="col-md-6">@include('partials.select', ['name' => 'source', 'label' => __('Came in by'), 'required' => true, 'options' => $sources, 'value' => 'phone'])</div>
        <div class="col-md-6">@include('partials.select', ['name' => 'branch_id', 'label' => __('Branch'), 'options' => $branches->pluck('name', 'id'), 'value' => $currentBranch, 'placeholder' => __('This branch')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'treatment', 'label' => __('Interested in'), 'maxlength' => 150, 'placeholder' => __('e.g. Braces, root canal, check-up')])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'preferred_date', 'label' => __('Wants to come on'), 'type' => 'date'])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'email', 'label' => __('E-mail'), 'type' => 'email', 'maxlength' => 120])</div>
        <div class="col-12"><label for="message" class="form-label">{{ __('What they said') }}</label><textarea name="message" id="message" rows="3" maxlength="1000" class="form-control">{{ old('message') }}</textarea></div>
    </div>
    <div class="card-footer d-flex justify-content-between"><a href="{{ route('enquiries.index') }}" class="btn btn-light">{{ __('Cancel') }}</a><button class="btn btn-primary px-4">{{ __('Save enquiry') }}</button></div>
</form>
@endsection
