<a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" title="WhatsApp reminder to {{ $followUp->patient->phone }}"><i class="bi bi-whatsapp"></i></a>
@can('manage', $followUp)
    @if ($followUp->status->isOpen())
        <button type="button" class="btn btn-sm btn-outline-info js-contact-fu" title="{{ __('Log a call, message or visit') }}"
                data-url="{{ route('follow-ups.contact', $followUp) }}" data-name="{{ $followUp->patient->name }}"><i class="bi bi-telephone-outbound"></i></button>
        @can('appointments.manage')
            <a href="{{ route('appointments.create', ['follow_up' => $followUp->id]) }}" class="btn btn-sm btn-primary" data-book-appt data-patient-id="{{ $followUp->patient_id }}" data-patient-label="{{ $followUp->patient->name }} · {{ $followUp->patient->phone }} · {{ $followUp->patient->uhid }}" data-doctor-id="{{ $followUp->doctor_id }}" data-reason="{{ $followUp->reason }}" data-follow-up="{{ $followUp->id }}" data-note="Booking from a follow-up ({{ $followUp->reason }}, due {{ format_date($followUp->follow_up_date) }}). Agree the time with the patient and save; the follow-up is marked completed when you do." title="{{ __('Book an appointment for this follow-up') }}"><i class="bi bi-calendar-plus me-1"></i>{{ __('Book') }}</a>
        @endcan
        <button type="button" class="btn btn-sm btn-outline-success js-action" title="{{ __('Mark completed') }}"
                data-url="{{ route('follow-ups.complete', $followUp) }}" data-method="POST"
                data-title="{{ __('Mark as completed?') }}" data-text="{{ e($followUp->patient->name) }} — {{ e($followUp->reason) }}" data-confirm="Yes, completed"><i class="bi bi-check2-circle"></i></button>
        @can('visits.manage')
            <a href="{{ route('visits.create', ['patient' => $followUp->patient_id, 'follow_up' => $followUp->id]) }}" data-modal-form class="btn btn-sm btn-outline-primary" title="{{ __('Complete and record a new visit') }}"><i class="bi bi-clipboard2-plus"></i></a>
        @endcan
        <a href="{{ route('follow-ups.edit', $followUp) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
        <button type="button" class="btn btn-sm btn-outline-secondary js-resched" title="{{ __('Reschedule') }}"
                data-url="{{ route('follow-ups.reschedule', $followUp) }}" data-date="{{ $followUp->follow_up_date->toDateString() }}"><i class="bi bi-calendar2-week"></i></button>
        <button type="button" class="btn btn-sm btn-outline-danger js-action" title="{{ __('Cancel') }}"
                data-url="{{ route('follow-ups.cancel', $followUp) }}" data-method="POST"
                data-title="{{ __('Cancel this follow-up?') }}" data-text="{{ e($followUp->patient->name) }} — {{ format_date($followUp->follow_up_date) }}" data-confirm="Yes, cancel it"><i class="bi bi-x-circle"></i></button>
    @endif
@endcan
