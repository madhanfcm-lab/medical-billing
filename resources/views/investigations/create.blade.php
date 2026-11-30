@extends('layouts.app')
@section('title', __('Request investigations'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('investigations.patient', $patient) }}">{{ __('Investigations') }}</a></li><li class="breadcrumb-item active">{{ $patient->name }}</li>@endsection

@section('content')
@include('partials.allergy-banner', ['patient' => $patient])
<form method="POST" action="{{ route('investigations.store', $patient) }}" class="card" novalidate data-loading-form>
    @csrf
    <div class="card-body row g-3">
        <div class="col-12"><strong>{{ $patient->name }}</strong> <span class="text-muted">{{ $patient->uhid }}</span>
            <div class="small text-muted">{{ __('Requesting a test does not bill it. Billing is a separate step.') }}</div></div>
        @if ($errors->any())<div class="col-12"><div class="alert alert-danger mb-0"><ul class="mb-0">@foreach (array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>@endif

        <div class="col-12">
            <h2 class="h6">{{ __('Tests from the catalogue') }}</h2>
            @forelse ($catalogue as $cat => $tests)
                <div class="mb-3"><div class="small text-uppercase text-muted mb-1">{{ $categories[$cat] ?? $cat }}</div>
                    <div class="row g-2">@foreach ($tests as $t)
                        <div class="col-12 col-md-6 col-xl-4"><div class="form-check border rounded px-4 py-2 h-100">
                            <input class="form-check-input" type="checkbox" name="catalogue[]" id="t{{ $t->id }}" value="{{ $t->id }}" @checked(in_array($t->id, (array) old('catalogue', [])))>
                            <label class="form-check-label w-100" for="t{{ $t->id }}">{{ $t->name }}
                                @if ($t->service)<span class="text-muted small d-block">{{ money($t->service->default_price) }}</span>@else<span class="text-muted small d-block">{{ __('No charge set') }}</span>@endif
                                @if ($t->preparation)<span class="text-muted small d-block">{{ $t->preparation }}</span>@endif</label>
                        </div></div>
                    @endforeach</div></div>
            @empty
                <p class="text-muted">{{ __('The catalogue is empty. Type the test below, or ask the administrator to add tests to the catalogue.') }}</p>
            @endforelse
        </div>

        <div class="col-12">
            <h2 class="h6">{{ __('Another test (not in the catalogue)') }}</h2>
            @for ($n = 0; $n < 3; $n++)
                <div class="row g-2 mb-2">
                    <div class="col-12 col-md-7"><input name="custom[{{ $n }}][name]" class="form-control" maxlength="150" placeholder="{{ __('Test name') }}" value="{{ old('custom.'.$n.'.name') }}" aria-label="{{ __('Test name') }}"></div>
                    <div class="col-12 col-md-5"><select name="custom[{{ $n }}][category]" class="form-select" aria-label="{{ __('Type') }}">@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(old('custom.'.$n.'.category') === $k)>{{ $l }}</option>@endforeach</select></div>
                </div>
            @endfor
            <div class="form-text">{{ __('A test typed here has no charge and cannot be billed until it is added to the catalogue.') }}</div>
        </div>

        <div class="col-md-4"><label class="form-label" for="requested_on">{{ __('Request date') }}</label><input id="requested_on" type="date" name="requested_on" class="form-control" max="{{ today()->toDateString() }}" value="{{ old('requested_on', today()->toDateString()) }}"></div>
        <div class="col-md-4"><label class="form-label" for="visit_id">{{ __('Visit (optional)') }}</label>
            <select id="visit_id" name="visit_id" class="form-select"><option value="">—</option>@foreach ($visits as $v)<option value="{{ $v->id }}" @selected((int) old('visit_id') === $v->id)>{{ format_date($v->visit_date) }}</option>@endforeach</select></div>
        @if ($doctors->isNotEmpty())
            <div class="col-md-4"><label class="form-label" for="doctor_id">{{ __('Requesting doctor') }}</label>
                <select id="doctor_id" name="doctor_id" class="form-select"><option value="">—</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((int) old('doctor_id') === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-12"><label class="form-label" for="clinical_notes">{{ __('Clinical notes / reason (optional)') }}</label><textarea id="clinical_notes" name="clinical_notes" rows="2" maxlength="2000" class="form-control">{{ old('clinical_notes') }}</textarea></div>
    </div>
    <div class="card-footer d-flex justify-content-end gap-2"><a class="btn btn-light" href="{{ route('investigations.patient', $patient) }}">{{ __('Cancel') }}</a><button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>{{ __('Request tests') }}</button></div>
</form>
@endsection
