@php
    $minutes = $a->waitingMinutes();
    $started = $a->consultation_started_at;
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-3 border-bottom queue-row">
    <div>
        <a href="{{ route('patients.show', $a->patient_id) }}" class="fw-semibold">{{ $a->patient->name }}</a>
        <span class="text-muted small ms-1">{{ $a->patient->uhid }}@if ($a->patient->ageText()) · {{ $a->patient->ageText() }}@endif</span>
        @if ($a->isWalkIn())<span class="badge text-bg-light border ms-1">{{ __('Walk-in') }}</span>@endif
        <div class="small text-muted">
            {{ $a->doctor->name }}@if ($a->reason) · {{ $a->reason }}@endif
            @if ($mode === 'waiting' && $minutes !== null) · <span class="@if ($minutes >= 30) text-danger fw-semibold @endif">{{ __('waiting :v1 min', ['v1' => $minutes]) }}</span>
            @elseif ($mode === 'with' && $started) · {{ __('since :v1', ['v1' => $started->format('h:i A')]) }} @endif
        </div>
    </div>
    <div class="d-flex flex-wrap gap-1">
        @can('startConsultation', $a)
            <form method="POST" action="{{ route('appointments.start-consultation', $a) }}">@csrf
                <button class="btn btn-sm btn-primary"><i class="bi bi-play-circle me-1"></i>{{ $mode === 'with' ? __('Open consultation') : __('Start consultation') }}</button></form>
        @endcan
        @if ($canBill && $a->visit_id)<a class="btn btn-sm btn-outline-primary" href="{{ route('invoices.create', ['visit' => $a->visit_id]) }}"><i class="bi bi-receipt me-1"></i>{{ __('Bill') }}</a>@endif
        @can('complete', $a)
            <button type="button" class="btn btn-sm btn-outline-secondary js-complete-override" title="{{ __('Close without a consultation (needs a reason)') }}"
                    data-url="{{ route('appointments.complete', $a) }}" data-name="{{ $a->patient->name }}"><i class="bi bi-slash-circle me-1"></i>{{ __('Close without consultation') }}</button>
        @endcan
    </div>
</div>
