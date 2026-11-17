@extends('layouts.app')
@section('title', $plan->title)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('patients.show', $patient) }}">{{ $patient->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('dental.show', $patient) }}">{{ __('Dental') }}</a></li>
    <li class="breadcrumb-item active">{{ \Illuminate\Support\Str::limit($plan->title, 40) }}</li>
@endsection
@section('actions')
    @if ($canManage)
        <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#planEditModal"><i class="bi bi-pencil me-1"></i>{{ __('Edit plan') }}</button>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#itemAddModal"><i class="bi bi-plus-lg me-1"></i>{{ __('Add procedure') }}</button>
    @endif
@endsection

@section('content')
@php
    $pg = $plan->progress();
    $pct = $pg['total'] ? round($pg['done'] / $pg['total'] * 100) : 0;
    $billable = $plan->items->filter(fn ($i) => $i->isBillable())->values();
@endphp
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-3">
        <div>
            <span class="badge {{ $plan->status->badge() }}">{{ $plan->status->label() }}</span>
            <span class="text-muted small ms-2">{{ $plan->doctor?->name ?? 'No doctor set' }}</span>
            <div class="text-muted small mt-1">
                @if ($plan->start_date){{ __('Started :v1 ·', ['v1' => format_date($plan->start_date)]) }} @endif
                @if ($plan->target_date){{ __('Target :v1 ·', ['v1' => format_date($plan->target_date)]) }} @endif
                {{ __('Created :v1', ['v1' => format_date($plan->created_at)]) }}
            </div>
            @if ($plan->diagnosis)<div class="mt-2"><strong>{{ __('Diagnosis:') }}</strong> {{ $plan->diagnosis }}</div>@endif
            @if ($plan->notes)<div class="mt-1 text-muted">{{ $plan->notes }}</div>@endif
        </div>
        <div class="text-end">
            <div class="fs-4 fw-semibold">{{ money(from_paise($plan->totalPaise())) }}</div>
            <div class="small text-muted">{{ __(':v1 of :v2 procedures done', ['v1' => $pg['done'], 'v2' => $pg['total']]) }}</div>
            <div class="progress mt-1" style="width:180px;height:6px" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width: {{ $pct }}%"></div></div>
        </div>
    </div>
</div></div>

@if ($canBill && $billable->isNotEmpty())
    @include('dental._bill_panel', ['items' => $billable, 'patient' => $patient, 'title' => __('Ready to bill from this plan'), 'uid' => 'p'])
@endif

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center"><strong>{{ __('Procedures') }}</strong>
        @if ($canManage && $plan->items->contains(fn ($i) => $i->status->isOpen() && ! $i->isBilled()))
            <button type="button" class="btn btn-sm btn-outline-danger js-action" data-url="{{ route('dental.plans.cancel-remaining', [$patient, $plan]) }}" data-method="POST"
                    data-title="{{ __('Cancel the open procedures?') }}" data-text="Pending, planned and in-progress procedures that are not billed will be cancelled. Completed and billed ones stay." data-confirm="Yes, cancel them">{{ __('Cancel remaining') }}</button>
        @endif
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0 dental-items">
        <thead><tr><th>{{ __('Procedure') }}</th><th>{{ __('Priority') }}</th><th>{{ __('Planned') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Price') }}</th><th>{{ __('Billing') }}</th>@if ($canManage)<th></th>@endif</tr></thead>
        <tbody>
        @forelse ($plan->items as $i)
            <tr class="{{ $i->status === \App\Enums\DentalStatus::Cancelled ? 'text-muted' : '' }}">
                <td>
                    <div class="fw-semibold {{ $i->status === \App\Enums\DentalStatus::Cancelled ? 'text-decoration-line-through' : '' }}">{{ $i->description }}</div>
                    <div class="small text-muted">
                        @if ($i->teeth){{ __('Tooth :v1 ·', ['v1' => implode(', ', $i->teeth)]) }} @endif{{ $i->service?->name }}@if ($i->doctor) · {{ $i->doctor->name }}@endif
                        @if ($i->completed_on) {{ __('· done :v1', ['v1' => format_date($i->completed_on)]) }}@endif
                        @if ($i->visit) {{ __('· visit :v1', ['v1' => format_date($i->visit->visit_date)]) }}@endif
                    </div>
                </td>
                <td><span class="badge {{ $i->priority->badge() }}">{{ $i->priority->label() }}</span></td>
                <td class="small">{{ $i->planned_date ? format_date($i->planned_date) : '—' }}</td>
                <td style="min-width: 210px">
                    @if ($canManage)
                        <form method="POST" action="{{ route('dental.items.status', [$patient, $i]) }}" class="d-flex flex-wrap gap-1 align-items-center dental-status-form">
                            @csrf
                            <select name="status" class="form-select form-select-sm w-auto" aria-label="Status of {{ $i->description }}">
                                @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($i->status === $s)>{{ $s->label() }}</option>@endforeach
                            </select>
                            <span class="dental-done-fields d-none d-flex gap-1">
                                <input type="date" name="completed_on" class="form-control form-control-sm w-auto" value="{{ ($i->completed_on ?? today())->toDateString() }}" max="{{ today()->toDateString() }}" aria-label="{{ __('Completed on') }}">
                                <select name="visit_id" class="form-select form-select-sm w-auto" aria-label="{{ __('Visit') }}"><option value="">{{ __('Visit…') }}</option>
                                    @foreach ($visits as $v)<option value="{{ $v->id }}" @selected($i->visit_id === $v->id)>{{ format_date($v->visit_date) }}</option>@endforeach</select>
                            </span>
                            <button class="btn btn-sm btn-light">{{ __('Update') }}</button>
                        </form>
                    @else
                        <span class="badge {{ $i->status->badge() }}">{{ $i->status->label() }}</span>
                    @endif
                </td>
                <td class="text-end">{{ money($i->estimated_price) }}@if (to_paise($i->discount_amount) > 0)<div class="small text-muted">{{ __('− :v1 discount', ['v1' => money($i->discount_amount)]) }}</div>@endif</td>
                <td class="small">
                    @if ($i->isBilled())
                        @can('invoices.view')<a href="{{ route('invoices.show', $i->invoice_id) }}">{{ $i->invoice->invoice_number }}</a>@else {{ __('Billed') }} @endcan
                    @elseif ($i->status->isBillable())<span class="badge bg-warning text-dark">{{ __('Not billed') }}</span>
                    @else — @endif
                </td>
                @if ($canManage)<td class="text-end"><button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#itemEdit{{ $i->id }}" aria-label="Edit {{ $i->description }}"><i class="bi bi-pencil"></i></button></td>@endif
            </tr>
        @empty
            <tr><td colspan="7">@include('partials.empty', ['icon' => 'bi-clipboard2', 'text' => __('No procedures in this plan.')])</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card"><div class="card-header"><strong>{{ __('Notes on this plan') }}</strong></div><div class="card-body">
            @if ($canManage)
                <form method="POST" action="{{ route('dental.notes.store', $patient) }}" class="mb-3" novalidate>
                    @csrf
                    <input type="hidden" name="dental_plan_id" value="{{ $plan->id }}">
                    <div class="row g-2">
                        <div class="col-md-4"><select name="type" class="form-select form-select-sm" aria-label="{{ __('Kind of note') }}">@foreach (\App\Enums\DentalNoteType::cases() as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach</select></div>
                        <div class="col-md-8"><select name="visit_id" class="form-select form-select-sm" aria-label="{{ __('Visit') }}"><option value="">{{ __('Visit (optional)') }}</option>@foreach ($visits as $v)<option value="{{ $v->id }}">{{ format_date($v->visit_date) }}</option>@endforeach</select></div>
                        <div class="col-12"><textarea name="body" rows="2" maxlength="5000" class="form-control form-control-sm" placeholder="{{ __('Write a note for this visit') }}" required aria-label="{{ __('Note') }}"></textarea></div>
                        <div class="col-12"><button class="btn btn-sm btn-primary">{{ __('Add note') }}</button></div>
                    </div>
                </form>
            @endif
            @forelse ($notes as $n)
                <div class="border-top pt-2 mt-2"><div class="small text-muted"><span class="badge bg-light text-dark border">{{ $n->type->label() }}</span> {{ format_date($n->noted_on) }}@if ($n->doctor) · {{ $n->doctor->name }}@endif</div>
                    <div style="white-space: pre-wrap">{{ $n->body }}</div></div>
            @empty<p class="text-muted mb-0">{{ __('No notes yet.') }}</p>@endforelse
        </div></div>
    </div>
    @if ($attachments !== null)
    <div class="col-lg-5">
        <div class="card"><div class="card-header d-flex justify-content-between"><strong>{{ __('Files for this plan') }}</strong><a class="small" href="{{ route('dental.show', $patient) }}#files">{{ __('Add / manage') }}</a></div>
            <ul class="list-group list-group-flush">
                @forelse ($attachments as $a)
                    <li class="list-group-item d-flex justify-content-between align-items-center"><span><i class="bi {{ $a->kind->icon() }} me-2"></i>{{ $a->title }}<span class="small text-muted"> · {{ $a->kind->label() }} · {{ format_date($a->taken_on) }}</span></span>
                        @if ($a->hasFile())<a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="{{ route('dental.attachments.show', [$patient, $a]) }}">{{ __('Open') }}</a>@endif</li>
                @empty<li class="list-group-item text-muted">{{ __('None yet.') }}</li>@endforelse
            </ul></div>
    </div>
    @endif
</div>

@if ($canManage)
{{-- Edit plan --}}
<div class="modal fade" id="planEditModal" tabindex="-1" aria-labelledby="planEditTitle" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('dental.plans.update', [$patient, $plan]) }}" class="modal-content" novalidate>
        @csrf @method('PUT')
        <div class="modal-header"><h2 class="modal-title h5" id="planEditTitle">{{ __('Edit plan') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body row g-3">
            <div class="col-md-8">@include('partials.field', ['name' => 'title', 'id' => 'pe-title', 'label' => __('Plan title'), 'value' => $plan->title, 'required' => true, 'maxlength' => 150])</div>
            <div class="col-md-4"><label class="form-label" for="pe-doctor">{{ __('Responsible doctor') }}</label><select name="doctor_id" id="pe-doctor" class="form-select"><option value="">{{ __('Not set') }}</option>
                @foreach ($doctors as $d)<option value="{{ $d->id }}" @selected($plan->doctor_id === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label" for="pe-diag">{{ __('Diagnosis') }}</label><textarea name="diagnosis" id="pe-diag" rows="2" maxlength="2000" class="form-control">{{ $plan->diagnosis }}</textarea></div>
            <div class="col-md-6"><label class="form-label" for="pe-notes">{{ __('Notes') }}</label><textarea name="notes" id="pe-notes" rows="2" maxlength="2000" class="form-control">{{ $plan->notes }}</textarea></div>
            <div class="col-md-6"><label class="form-label" for="pe-start">{{ __('Start date') }}</label><input type="date" name="start_date" id="pe-start" class="form-control" value="{{ $plan->start_date?->toDateString() }}"></div>
            <div class="col-md-6"><label class="form-label" for="pe-target">{{ __('Target completion') }}</label><input type="date" name="target_date" id="pe-target" class="form-control" value="{{ $plan->target_date?->toDateString() }}"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Save') }}</button></div>
    </form>
</div></div>

{{-- Add procedure --}}
<div class="modal fade" id="itemAddModal" tabindex="-1" aria-labelledby="itemAddTitle" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('dental.items.store', [$patient, $plan]) }}" class="modal-content" novalidate data-dental-form>
        @csrf
        <div class="modal-header"><h2 class="modal-title h5" id="itemAddTitle">{{ __('Add a procedure') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body">@include('dental._item_fields', ['prefix' => '', 'item' => null, 'uid' => 'add', 'teethDefault' => []])</div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Add to plan') }}</button></div>
    </form>
</div></div>

{{-- Edit procedures --}}
@foreach ($plan->items as $i)
<div class="modal fade" id="itemEdit{{ $i->id }}" tabindex="-1" aria-labelledby="itemEditTitle{{ $i->id }}" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('dental.items.update', [$patient, $i]) }}" class="modal-content" novalidate data-dental-form>
        @csrf @method('PUT')
        <div class="modal-header"><h2 class="modal-title h5" id="itemEditTitle{{ $i->id }}">{{ __('Edit procedure') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body">
            @if ($i->isBilled())<div class="alert alert-info small">{{ __('This procedure is on bill :v1: its service and price can no longer be changed.', ['v1' => $i->invoice->invoice_number]) }}</div>@endif
            @include('dental._item_fields', ['prefix' => '', 'item' => $i, 'uid' => 'e'.$i->id, 'teethDefault' => []])
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Save changes') }}</button></div>
    </form>
</div></div>
@endforeach
@include('dental._picker_modal')
@endif
@endsection
