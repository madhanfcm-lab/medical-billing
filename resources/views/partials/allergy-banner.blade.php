{{--
    The patient's allergy information, stated exactly as the record holds it. Params: $patient, optional $compact (smaller, for modals).
    Three states, never merged: allergies recorded / "no known allergies" confirmed / not recorded (unknown). Missing information is never shown as "none".
--}}
@php
    $state = $patient->allergyState();
    $when = $patient->allergies_verified_at;
    $compact = $compact ?? false;
@endphp
@if ($state === 'recorded')
    <div class="alert alert-danger allergy-banner {{ $compact ? 'py-2 px-3' : '' }} mb-3" role="alert" data-allergy-state="recorded">
        <div class="d-flex gap-2"><i class="bi bi-exclamation-triangle-fill fs-5"></i>
            <div><div class="fw-bold text-uppercase small">{{ __('Allergies') }}</div>
                <div class="fw-semibold" style="white-space:pre-line">{{ $patient->allergies }}</div>
                <div class="small mt-1 opacity-75">{{ $when ? __('Reviewed with the patient on :v1.', ['v1' => format_date($when)]) : __('Not yet reviewed with the patient: confirm before prescribing.') }}</div></div></div>
    </div>
@elseif ($state === 'none_known')
    <div class="alert alert-success allergy-banner {{ $compact ? 'py-2 px-3' : '' }} mb-3" role="status" data-allergy-state="none_known">
        <i class="bi bi-check-circle-fill me-1"></i><strong>{{ __('No known allergies') }}</strong> <span class="small">{{ $when ? __('(confirmed :v1)', ['v1' => format_date($when)]) : '' }}</span>
    </div>
@else
    <div class="alert alert-warning allergy-banner {{ $compact ? 'py-2 px-3' : '' }} mb-3" role="alert" data-allergy-state="unknown">
        <i class="bi bi-question-circle-fill me-1"></i><strong>{{ __('Allergy status not recorded.') }}</strong> {{ __('Ask the patient before prescribing. This is not the same as "no allergies".') }}
    </div>
@endif
