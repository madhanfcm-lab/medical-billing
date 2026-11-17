{{-- The add/edit dialogs of the medical record. public/js/modules/records.js fills them (action URL, method and values) when a [data-records-open] button is clicked. --}}
@php
    $modalErrors = fn ($id) => old('_modal') === $id && $errors->any();
@endphp

@if ($canManage)
{{-- Condition --}}
<div class="modal fade" id="conditionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" class="modal-content records-modal-form" novalidate>
    @csrf <input type="hidden" name="_method" value="POST"><input type="hidden" name="_modal" value="conditionModal"><input type="hidden" name="_action" value="">
    <div class="modal-header"><h5 class="modal-title" data-records-title>Condition</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        @if ($modalErrors('conditionModal'))<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        <div class="mb-3"><label class="form-label" for="cond-name">Condition <span class="text-danger">*</span></label><input id="cond-name" name="name" class="form-control" maxlength="150" required placeholder="e.g. Type 2 diabetes"></div>
        <div class="row g-3 mb-3">
            <div class="col-6"><label class="form-label" for="cond-status">Status</label>
                <select id="cond-status" name="status" class="form-select">@foreach (\App\Enums\ConditionStatus::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div class="col-6"><label class="form-label" for="cond-date">Diagnosed on</label><input id="cond-date" type="date" name="diagnosed_on" class="form-control" max="{{ today()->toDateString() }}"></div>
        </div>
        <div><label class="form-label" for="cond-notes">Notes</label><textarea id="cond-notes" name="notes" rows="2" maxlength="2000" class="form-control"></textarea></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
</form></div></div>

{{-- Medication --}}
<div class="modal fade" id="medicationModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" class="modal-content records-modal-form" novalidate>
    @csrf <input type="hidden" name="_method" value="POST"><input type="hidden" name="_modal" value="medicationModal"><input type="hidden" name="_action" value="">
    <div class="modal-header"><h5 class="modal-title" data-records-title>Medication</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        @if ($modalErrors('medicationModal'))<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        <div class="mb-3"><label class="form-label" for="med-name">Medicine <span class="text-danger">*</span></label><input id="med-name" name="name" class="form-control" maxlength="150" required></div>
        <div class="row g-3 mb-3">
            <div class="col-6"><label class="form-label" for="med-dosage">Dose</label><input id="med-dosage" name="dosage" class="form-control" maxlength="100" placeholder="e.g. 500 mg"></div>
            <div class="col-6"><label class="form-label" for="med-freq">How often</label><input id="med-freq" name="frequency" class="form-control" maxlength="100" placeholder="e.g. twice a day"></div>
            <div class="col-6"><label class="form-label" for="med-start">Started</label><input id="med-start" type="date" name="started_on" class="form-control"></div>
            <div class="col-6"><label class="form-label" for="med-stop">Stopped</label><input id="med-stop" type="date" name="stopped_on" class="form-control"></div>
        </div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_current" id="med-current" value="1"><label class="form-check-label" for="med-current">Still taking it</label></div>
        <div><label class="form-label" for="med-notes">Notes</label><textarea id="med-notes" name="notes" rows="2" maxlength="2000" class="form-control"></textarea></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
</form></div></div>

{{-- Clinical note --}}
<div class="modal fade" id="noteModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><form method="POST" class="modal-content records-modal-form" novalidate>
    @csrf <input type="hidden" name="_method" value="POST"><input type="hidden" name="_modal" value="noteModal"><input type="hidden" name="_action" value="">
    <div class="modal-header"><h5 class="modal-title" data-records-title>Note</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        @if ($modalErrors('noteModal'))<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        <div class="row g-3 mb-3">
            <div class="col-md-4"><label class="form-label" for="note-type">Kind</label>
                <select id="note-type" name="type" class="form-select">@foreach (\App\Enums\ClinicalNoteType::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="note-date">Date <span class="text-danger">*</span></label><input id="note-date" type="date" name="noted_on" class="form-control" max="{{ today()->toDateString() }}" required></div>
            <div class="col-md-4"><label class="form-label" for="note-visit">Visit (optional)</label>
                <select id="note-visit" name="visit_id" class="form-select"><option value="">Not linked</option>@foreach ($visits as $v)<option value="{{ $v->id }}">{{ $visitLabel($v) }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label" for="note-title">Title / diagnosis</label><input id="note-title" name="title" class="form-control" maxlength="150" placeholder="e.g. Irreversible pulpitis"></div>
            <div class="col-md-6"><label class="form-label" for="note-doctor">Doctor</label>
                @if ($ownDoctorId)<input type="hidden" name="doctor_id" value="{{ $ownDoctorId }}"><input class="form-control" value="{{ $doctors->firstWhere('id', $ownDoctorId)?->name }}" disabled>
                @else<select id="note-doctor" name="doctor_id" class="form-select"><option value="">—</option>@foreach ($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif</div>
        </div>
        <div><label class="form-label" for="note-body">Note <span class="text-danger">*</span></label><textarea id="note-body" name="body" rows="6" maxlength="8000" class="form-control" required></textarea></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save note</button></div>
</form></div></div>
@endif

@if ($canPrescribe)
{{-- Prescription --}}
<div class="modal fade" id="rxModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl"><form method="POST" class="modal-content records-modal-form" novalidate>
    @csrf <input type="hidden" name="_method" value="POST"><input type="hidden" name="_modal" value="rxModal"><input type="hidden" name="_action" value="">
    <div class="modal-header"><h5 class="modal-title" data-records-title>Prescription</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        @if ($modalErrors('rxModal'))<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        <div class="row g-3 mb-3">
            <div class="col-md-3"><label class="form-label" for="rx-date">Date <span class="text-danger">*</span></label><input id="rx-date" type="date" name="prescribed_on" class="form-control" max="{{ today()->toDateString() }}" required></div>
            <div class="col-md-4"><label class="form-label" for="rx-doctor">Doctor</label>
                @if ($ownDoctorId)<input type="hidden" name="doctor_id" value="{{ $ownDoctorId }}"><input class="form-control" value="{{ $doctors->firstWhere('id', $ownDoctorId)?->name }}" disabled>
                @else<select id="rx-doctor" name="doctor_id" class="form-select"><option value="">—</option>@foreach ($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@endif</div>
            <div class="col-md-5"><label class="form-label" for="rx-visit">Visit (optional)</label>
                <select id="rx-visit" name="visit_id" class="form-select"><option value="">Not linked</option>@foreach ($visits as $v)<option value="{{ $v->id }}">{{ $visitLabel($v) }}</option>@endforeach</select></div>
            <div class="col-12"><label class="form-label" for="rx-dx">Diagnosis</label><input id="rx-dx" name="diagnosis" class="form-control" maxlength="2000"></div>
        </div>
        <div class="d-flex justify-content-between align-items-center mb-2"><label class="form-label mb-0">Medicines <span class="text-danger">*</span></label><button type="button" class="btn btn-sm btn-light" data-records-add-item><i class="bi bi-plus-lg me-1"></i>Add medicine</button></div>
        <div class="records-rx-items" data-records-items></div>
        <div class="mt-3"><label class="form-label" for="rx-advice">Advice to the patient</label><textarea id="rx-advice" name="advice" rows="2" maxlength="4000" class="form-control"></textarea></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save prescription</button></div>
</form></div></div>
@endif

@if ($canDocuments)
{{-- Document upload --}}
<div class="modal fade" id="docModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" enctype="multipart/form-data" class="modal-content records-modal-form" novalidate>
    @csrf <input type="hidden" name="_method" value="POST"><input type="hidden" name="_modal" value="docModal"><input type="hidden" name="_action" value="">
    <div class="modal-header"><h5 class="modal-title" data-records-title>Attach a document</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        @if ($modalErrors('docModal'))<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        <div class="mb-3"><label class="form-label" for="doc-file">File <span class="text-danger">*</span></label><input id="doc-file" type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" required></div>
        <div class="mb-3"><label class="form-label" for="doc-title">Title <span class="text-danger">*</span></label><input id="doc-title" name="title" class="form-control" maxlength="150" required placeholder="e.g. OPG X-ray, blood sugar report"></div>
        <div class="row g-3 mb-3">
            <div class="col-6"><label class="form-label" for="doc-cat">Type</label>
                <select id="doc-cat" name="category" class="form-select">@foreach (\App\Enums\DocumentCategory::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            <div class="col-6"><label class="form-label" for="doc-date">Document date</label><input id="doc-date" type="date" name="document_date" class="form-control" max="{{ today()->toDateString() }}"></div>
            <div class="col-12"><label class="form-label" for="doc-visit">Visit (optional)</label>
                <select id="doc-visit" name="visit_id" class="form-select"><option value="">Not linked</option>@foreach ($visits as $v)<option value="{{ $v->id }}">{{ $visitLabel($v) }}</option>@endforeach</select></div>
        </div>
        <div><label class="form-label" for="doc-notes">Notes</label><textarea id="doc-notes" name="notes" rows="2" maxlength="1000" class="form-control"></textarea></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="bi bi-upload me-1"></i>Upload</button></div>
</form></div></div>
@endif
