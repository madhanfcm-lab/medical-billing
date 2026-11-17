@extends('layouts.app')
@section('title', 'Dental · '.$patient->name)
@section('hide-header', '1')

@section('content')
<nav aria-label="{{ __('breadcrumb') }}" class="mb-3"><ol class="breadcrumb mb-0">
    <li class="breadcrumb-item"><a href="{{ route('patients.index') }}">{{ __('Patients') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('patients.show', $patient) }}">{{ $patient->uhid }}</a></li>
    <li class="breadcrumb-item active">{{ __('Dental') }}</li>
</ol></nav>

<div class="dental-head card mb-3"><div class="card-body d-flex flex-wrap align-items-center gap-3">
    <div>
        <h1 class="h4 mb-1"><i class="bi bi-emoji-smile me-2 text-primary"></i>{{ $patient->name }}</h1>
        <div class="text-muted small">{{ $patient->uhid }} · {{ $patient->gender->label() }} · {{ $patient->age_label }} · {{ $patient->phone }}</div>
        @if ($patient->allergies)<div class="small text-danger mt-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $patient->allergies }}</div>@endif
    </div>
    <div class="ms-auto d-flex flex-wrap gap-2">
        <a href="{{ route('patients.show', $patient) }}" class="btn btn-light"><i class="bi bi-person me-1"></i>{{ __('Patient page') }}</a>
        @if ($canManage)<a href="{{ route('dental.plans.create', $patient) }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New treatment plan') }}</a>@endif
    </div>
</div></div>

@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<ul class="nav nav-tabs mb-3" role="tablist" id="dentalTabs">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#dental-chart" type="button" role="tab">{{ __('Tooth chart') }}</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#dental-plans" type="button" role="tab">{{ __('Treatment plans') }}
        @if ($billable->isNotEmpty() && $canBill)<span class="badge bg-warning text-dark ms-1" title="{{ __('Approved procedures waiting to be billed') }}">{{ __(':v1 to bill', ['v1' => $billable->count()]) }}</span>@endif</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#dental-notes" type="button" role="tab">{{ __('Clinical notes') }}</button></li>
    @if ($attachments !== null)
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#dental-files" type="button" role="tab">{{ __('X-rays, photos & consent') }}</button></li>
    @endif
</ul>

<div class="tab-content">
{{-- ───────── Tooth chart ───────── --}}
<div class="tab-pane fade show active" id="dental-chart" role="tabpanel"
     data-dental-chart data-patient="{{ $patient->id }}" data-plan-url="{{ route('dental.plans.create', $patient) }}"
     data-void-url="{{ route('dental.findings.void', [$patient, '__ID__']) }}" data-plan-show-url="{{ route('dental.plans.show', [$patient, '__ID__']) }}">
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card"><div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="dental-legend" aria-label="{{ __('Legend') }}">
                        @foreach ($conditions as $c)<span class="dental-legend-item"><i style="background: {{ $c->color() }}"></i>{{ $c->label() }}</span>@endforeach
                        <span class="dental-legend-item"><i class="dental-dot dental-dot-plan"></i>{{ __('Planned') }}</span>
                        <span class="dental-legend-item"><i class="dental-dot dental-dot-done"></i>{{ __('Treated') }}</span>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="dentalPrimaryToggle" @checked($showPrimary)>
                        <label class="form-check-label small" for="dentalPrimaryToggle">{{ __('Show primary teeth') }}</label>
                    </div>
                </div>
                <p class="text-muted small mb-2">{!! __('Patient\'s right is on the left of the chart (FDI numbering). Click a tooth to see its history, record a finding or plan treatment.') !!}</p>
                @include('dental._chart', ['chart' => $chart, 'primary' => $showPrimary])
            </div></div>
        </div>

        <div class="col-xl-4">
            <div class="card dental-panel" id="dentalPanel" aria-live="polite">
                <div class="card-body">
                    <div id="dentalPanelEmpty">
                        <h2 class="h6 mb-2">{{ __('Teeth with findings') }}</h2>
                        @forelse ($summary as $s)
                            <button type="button" class="dental-sum-row" data-pick="{{ $s['tooth'] }}">
                                <span class="dental-sum-swatch" style="background: {{ $s['color'] }}"></span>
                                <strong>{{ $s['tooth'] }}</strong><span class="text-muted small ms-2">{{ $s['condition_label'] }}</span>
                            </button>
                        @empty
                            @include('partials.empty', ['icon' => 'bi-emoji-smile', 'text' => __('No findings recorded yet. Click a tooth to start.')])
                        @endforelse
                    </div>

                    <div id="dentalPanelTooth" hidden>
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div><h2 class="h6 mb-1" id="dentalToothName"></h2><span class="badge" id="dentalToothCondition"></span></div>
                            <button type="button" class="btn-close" id="dentalToothClose" aria-label="{{ __('Close') }}"></button>
                        </div>

                        @if ($canManage)
                            <a id="dentalPlanLink" href="#" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-clipboard2-plus me-1"></i>{{ __('Plan treatment for this tooth') }}</a>
                            <form method="POST" action="{{ route('dental.findings.store', $patient) }}" class="mt-3 dental-finding-form" novalidate>
                                @csrf
                                <input type="hidden" name="tooth" id="dentalFindingTooth">
                                <h3 class="h6">{{ __('Record a finding') }}</h3>
                                <div class="mb-2"><label class="form-label small mb-1" for="dentalCondition">{{ __('What was found') }}</label>
                                    <select name="condition" id="dentalCondition" class="form-select form-select-sm" required>
                                        <option value="">{{ __('Select…') }}</option>
                                        @foreach ($conditions as $c)<option value="{{ $c->value }}" @selected(old('condition') === $c->value)>{{ $c->label() }}</option>@endforeach
                                    </select></div>
                                <div class="mb-2"><span class="form-label small d-block mb-1">{{ __('Surfaces (optional)') }}</span>
                                    @foreach (\App\Support\DentalNotation::SURFACES as $k => $label)
                                        <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="surfaces[]" value="{{ $k }}" id="surf{{ $k }}"><label class="form-check-label small" for="surf{{ $k }}" title="{{ $label }}">{{ $k }}</label></div>
                                    @endforeach</div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6"><label class="form-label small mb-1" for="dentalDate">{{ __('Date') }}</label><input type="date" name="recorded_on" id="dentalDate" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                                    <div class="col-6"><label class="form-label small mb-1" for="dentalVisit">{{ __('Visit (optional)') }}</label>
                                        <select name="visit_id" id="dentalVisit" class="form-select form-select-sm"><option value="">—</option>
                                            @foreach ($visits as $v)<option value="{{ $v->id }}">{{ format_date($v->visit_date) }} · {{ $v->doctor->name }}</option>@endforeach</select></div>
                                </div>
                                <div class="mb-2"><label class="form-label small mb-1" for="dentalNotes">{{ __('Notes') }}</label><textarea name="notes" id="dentalNotes" rows="2" maxlength="1000" class="form-control form-control-sm"></textarea></div>
                                <button class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save finding') }}</button>
                            </form>
                        @endif

                        <h3 class="h6 mt-4">{{ __('Treatments') }}</h3>
                        <div id="dentalTreatments" class="small"></div>
                        <h3 class="h6 mt-3">{{ __('History') }}</h3>
                        <ul class="list-unstyled small mb-0" id="dentalHistory"></ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script type="application/json" id="dentalData">@json($chart)</script>
</div>

{{-- ───────── Treatment plans ───────── --}}
<div class="tab-pane fade" id="dental-plans" role="tabpanel">
    @if ($canBill && $billable->isNotEmpty())
        @include('dental._bill_panel', ['items' => $billable, 'patient' => $patient, 'title' => __('Approved procedures ready to bill')])
    @endif

    @forelse ($plans as $plan)
        @php $pg = $plan->progress(); $pct = $pg['total'] ? round($pg['done'] / $pg['total'] * 100) : 0; @endphp
        <div class="card mb-3"><div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <a href="{{ route('dental.plans.show', [$patient, $plan]) }}" class="fw-semibold fs-6">{{ $plan->title }}</a>
                    <span class="badge {{ $plan->status->badge() }} ms-2">{{ $plan->status->label() }}</span>
                    <div class="text-muted small">{{ __(':v1 · started :v2', ['v1' => $plan->doctor?->name ?? 'No doctor set', 'v2' => $plan->start_date ? format_date($plan->start_date) : format_date($plan->created_at)]) }}@if ($plan->target_date) {{ __('· target :v1', ['v1' => format_date($plan->target_date)]) }}@endif</div>
                </div>
                <div class="text-end"><div class="fw-semibold">{{ money(from_paise($plan->totalPaise())) }}</div><div class="small text-muted">{{ __(':v1 of :v2 done', ['v1' => $pg['done'], 'v2' => $pg['total']]) }}</div></div>
            </div>
            <div class="progress my-2" style="height:6px" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width: {{ $pct }}%"></div></div>
            <div class="d-flex flex-wrap gap-1">
                @foreach ($plan->items as $i)
                    <span class="badge {{ $i->status->badge() }} fw-normal" title="{{ $i->status->label() }}">{{ $i->description }}@if ($i->teeth) · {{ implode(',', $i->teeth) }}@endif</span>
                @endforeach
            </div>
        </div></div>
    @empty
        @include('partials.empty', ['icon' => 'bi-clipboard2-pulse', 'text' => __('No treatment plans yet.')])
    @endforelse
</div>

{{-- ───────── Notes ───────── --}}
<div class="tab-pane fade" id="dental-notes" role="tabpanel">
    <div class="row g-3">
        @if ($canManage)
        <div class="col-lg-4">
            <div class="card"><div class="card-body">
                <h2 class="h6">{{ __('Add a note') }}</h2>
                <form method="POST" action="{{ route('dental.notes.store', $patient) }}" novalidate>
                    @csrf
                    <div class="mb-2"><label class="form-label small mb-1" for="noteType">{{ __('Kind') }}</label>
                        <select name="type" id="noteType" class="form-select form-select-sm" required>@foreach ($noteTypes as $t)<option value="{{ $t->value }}" @selected(old('type') === $t->value)>{{ $t->label() }}</option>@endforeach</select></div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><label class="form-label small mb-1" for="noteTooth">{{ __('Tooth (optional)') }}</label>
                            <select name="tooth" id="noteTooth" class="form-select form-select-sm"><option value="">—</option>@foreach (\App\Support\DentalNotation::all() as $t)<option value="{{ $t }}" @selected(old('tooth') === $t)>{{ $t }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label small mb-1" for="notePlan">{{ __('Plan (optional)') }}</label>
                            <select name="dental_plan_id" id="notePlan" class="form-select form-select-sm"><option value="">—</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ \Illuminate\Support\Str::limit($p->title, 28) }}</option>@endforeach</select></div>
                    </div>
                    <div class="mb-2"><label class="form-label small mb-1" for="noteVisit">{{ __('Visit (optional)') }}</label>
                        <select name="visit_id" id="noteVisit" class="form-select form-select-sm"><option value="">—</option>@foreach ($visits as $v)<option value="{{ $v->id }}">{{ format_date($v->visit_date) }} · {{ $v->doctor->name }}</option>@endforeach</select></div>
                    <div class="mb-2"><label class="form-label small mb-1" for="noteBody">{{ __('Note') }} <span class="text-danger">*</span></label>
                        <textarea name="body" id="noteBody" rows="5" maxlength="5000" class="form-control @error('body') is-invalid @enderror" required>{{ old('body') }}</textarea>
                        <div class="invalid-feedback">{{ $errors->first('body') ?: 'Write the note.' }}</div></div>
                    <button class="btn btn-primary btn-sm">{{ __('Save note') }}</button>
                </form>
            </div></div>
        </div>
        @endif
        <div class="{{ $canManage ? 'col-lg-8' : 'col-12' }}">
            @forelse ($notes as $n)
                <div class="card mb-2"><div class="card-body py-2">
                    <div class="d-flex justify-content-between small text-muted">
                        <span><span class="badge bg-light text-dark border">{{ $n->type->label() }}</span> @if ($n->tooth){{ __('· tooth :v1', ['v1' => $n->tooth]) }} @endif @if ($n->plan)· {{ $n->plan->title }} @endif</span>
                        <span>{{ format_date($n->noted_on) }}@if ($n->doctor) · {{ $n->doctor->name }}@endif</span>
                    </div>
                    <div class="mt-1" style="white-space: pre-wrap">{{ $n->body }}</div>
                </div></div>
            @empty
                @include('partials.empty', ['icon' => 'bi-journal-text', 'text' => __('No clinical notes yet.')])
            @endforelse
        </div>
    </div>
</div>

{{-- ───────── Files ───────── --}}
@if ($attachments !== null)
<div class="tab-pane fade" id="dental-files" role="tabpanel">
    <div class="row g-3">
        @if ($canManage)
        <div class="col-lg-4">
            <div class="card"><div class="card-body">
                <h2 class="h6">{{ __('Add X-ray, photo or consent') }}</h2>
                <form method="POST" action="{{ route('dental.attachments.store', $patient) }}" enctype="multipart/form-data" id="dentalFileForm" novalidate>
                    @csrf
                    <div class="mb-2"><label class="form-label small mb-1" for="fileKind">{{ __('Kind') }}</label>
                        <select name="kind" id="fileKind" class="form-select form-select-sm" required>@foreach ($kinds as $k)<option value="{{ $k->value }}" data-file="{{ $k->fileRequired() ? 1 : 0 }}" @selected(old('kind') === $k->value)>{{ $k->label() }}</option>@endforeach</select></div>
                    <div class="mb-2"><label class="form-label small mb-1" for="fileTitle">{{ __('Title') }} <span class="text-danger">*</span></label>
                        <input name="title" id="fileTitle" maxlength="150" class="form-control form-control-sm @error('title') is-invalid @enderror" value="{{ old('title') }}" required>
                        <div class="invalid-feedback">{{ $errors->first('title') ?: 'Give the file a short title.' }}</div></div>
                    <div class="mb-2"><label class="form-label small mb-1" for="fileInput">{{ __('File (JPG, PNG, WebP or PDF, up to 10 MB)') }} <span class="text-danger" id="fileStar">*</span></label>
                        <input type="file" name="file" id="fileInput" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" class="form-control form-control-sm @error('file') is-invalid @enderror">
                        <div class="invalid-feedback">{{ $errors->first('file') ?: 'Choose a file.' }}</div></div>
                    <div class="mb-2 d-none" id="consentBy"><label class="form-label small mb-1" for="fileSigned">{{ __('Consent given by') }} <span class="text-danger">*</span></label>
                        <input name="signed_by" id="fileSigned" maxlength="150" class="form-control form-control-sm @error('signed_by') is-invalid @enderror" value="{{ old('signed_by', $patient->name) }}">
                        <div class="invalid-feedback">{{ $errors->first('signed_by') ?: 'Write who gave the consent.' }}</div></div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><label class="form-label small mb-1" for="fileTooth">{{ __('Tooth') }}</label>
                            <select name="tooth" id="fileTooth" class="form-select form-select-sm"><option value="">—</option>@foreach (\App\Support\DentalNotation::all() as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label small mb-1" for="fileDate">{{ __('Date') }}</label><input type="date" name="taken_on" id="fileDate" class="form-control form-control-sm" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}"></div>
                    </div>
                    <div class="mb-2"><label class="form-label small mb-1" for="filePlan">{{ __('Plan (optional)') }}</label>
                        <select name="dental_plan_id" id="filePlan" class="form-select form-select-sm"><option value="">—</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ \Illuminate\Support\Str::limit($p->title, 36) }}</option>@endforeach</select></div>
                    <div class="mb-2"><label class="form-label small mb-1" for="fileNotes">{{ __('Notes') }}</label><textarea name="notes" id="fileNotes" rows="2" maxlength="2000" class="form-control form-control-sm"></textarea></div>
                    <button class="btn btn-primary btn-sm"><i class="bi bi-upload me-1"></i>{{ __('Save') }}</button>
                    <div class="form-text">{{ __('Files are stored privately and can only be opened by signed-in clinical staff.') }}</div>
                </form>
            </div></div>
        </div>
        @endif
        <div class="{{ $canManage ? 'col-lg-8' : 'col-12' }}">
            @if ($attachments->isEmpty())
                @include('partials.empty', ['icon' => 'bi-file-earmark-medical', 'text' => __('No X-rays, photos or consent records yet.')])
            @else
                <div class="row g-2">
                    @foreach ($attachments as $a)
                        <div class="col-md-6"><div class="card h-100"><div class="card-body py-2 d-flex gap-3">
                            <div class="dental-thumb">
                                @if ($a->hasFile() && $a->isImage())
                                    <a href="{{ route('dental.attachments.show', [$patient, $a]) }}" target="_blank" rel="noopener"><img src="{{ route('dental.attachments.show', [$patient, $a]) }}" alt="{{ $a->title }}" loading="lazy"></a>
                                @else<i class="bi {{ $a->kind->icon() }}"></i>@endif
                            </div>
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-semibold text-truncate">{{ $a->title }}</div>
                                <div class="small text-muted">{{ $a->kind->label() }}@if ($a->tooth) {{ __('· tooth :v1', ['v1' => $a->tooth]) }}@endif · {{ format_date($a->taken_on) }}</div>
                                @if ($a->signed_by)<div class="small">{{ __('Consent by :v1', ['v1' => $a->signed_by]) }}</div>@endif
                                @if ($a->notes)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($a->notes, 80) }}</div>@endif
                                <div class="mt-1 d-flex gap-2">
                                    @if ($a->hasFile())
                                        <a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="{{ route('dental.attachments.show', [$patient, $a]) }}">{{ __('Open') }}</a>
                                        <a class="btn btn-sm btn-light" href="{{ route('dental.attachments.show', [$patient, $a, 'download' => 1]) }}">{{ __('Download') }}</a>
                                    @else<span class="badge bg-light text-dark border">{{ __('Recorded without a file') }}</span>@endif
                                    @if ($canManage)
                                        <button type="button" class="btn btn-sm btn-outline-danger js-action" data-url="{{ route('dental.attachments.destroy', [$patient, $a]) }}" data-method="DELETE"
                                                data-title="{{ __('Archive this record?') }}" data-text="It leaves the list but stays on record." data-confirm="Yes, archive">{{ __('Archive') }}</button>
                                    @endif
                                </div>
                            </div>
                        </div></div></div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endif
</div>

{{-- Void a finding --}}
@if ($canManage)
<div class="modal fade" id="dentalVoidModal" tabindex="-1" aria-labelledby="dentalVoidTitle" aria-hidden="true"><div class="modal-dialog">
    <form method="POST" action="#" class="modal-content" id="dentalVoidForm">
        @csrf
        <div class="modal-header"><h2 class="modal-title h5" id="dentalVoidTitle">{{ __('Void this entry') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body">
            <p class="small text-muted">{{ __('The entry stays in the history, struck through. Use this for a wrong entry.') }}</p>
            <label class="form-label" for="dentalVoidReason">{{ __('Reason') }} <span class="text-danger">*</span></label>
            <input name="reason" id="dentalVoidReason" class="form-control" maxlength="255" required>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-danger">{{ __('Void entry') }}</button></div>
    </form>
</div></div>
@endif
@endsection
