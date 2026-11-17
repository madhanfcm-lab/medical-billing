{{-- Medical alerts card for the patient page. Allergies, blood group and emergency contact are visible to everyone who can open the patient; the rest needs records.view. --}}
@php
    $summary = app(\App\Services\PatientRecordService::class)->alertSummary($patient, auth()->user());
    $mayOpen = auth()->user()->can('viewRecords', $patient) || auth()->user()->can('viewDocuments', $patient);
@endphp
<div class="card mb-3 records-card">
    <div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-journal-medical me-1"></i>{{ __('Medical alerts') }}</span>
        @if ($mayOpen)<a href="{{ route('records.index', $patient) }}" class="btn btn-sm btn-outline-primary">{{ __('Medical record') }}</a>@endif</div>
    <div class="card-body">
        <dl class="records-glance mb-0">
            <dt>{{ __('Allergies') }}</dt><dd>@if ($patient->allergies)<span class="text-danger fw-semibold">{{ $patient->allergies }}</span>@else {{ __('None recorded') }} @endif</dd>
            <dt>{{ __('Blood group') }}</dt><dd>{{ $patient->blood_group?->value ?? '—' }}</dd>
            <dt>{{ __('Emergency contact') }}</dt>
            <dd>@if ($patient->emergency_contact_name || $patient->emergency_contact_phone){{ $patient->emergency_contact_name }} @if ($patient->emergency_contact_phone)<a href="tel:{{ $patient->emergency_contact_phone }}">{{ $patient->emergency_contact_phone }}</a>@endif @else — @endif</dd>
            @if ($summary['clinical'])
                <dt>{{ __('Conditions') }}</dt><dd>@forelse ($summary['conditions'] as $c)<span class="badge {{ $c->status->badge() }} me-1">{{ $c->name }}</span>@empty — @endforelse</dd>
                <dt>{{ __('Current medicines') }}</dt><dd>@forelse ($summary['medications'] as $m)<span class="badge bg-light text-dark border me-1">{{ $m->name }}</span>@empty — @endforelse</dd>
            @endif
        </dl>
    </div>
</div>
