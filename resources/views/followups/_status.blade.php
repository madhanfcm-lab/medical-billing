@php $s = $followUp->status; @endphp
@if ($s === \App\Enums\FollowUpStatus::Scheduled && $followUp->isOverdue())
    <span class="badge {{ \App\Enums\FollowUpStatus::Missed->badge() }}">{{ __('Missed') }}</span>
@else
    <span class="badge {{ $s->badge() }}">{{ $s->label() }}</span>
@endif
@if ($s === \App\Enums\FollowUpStatus::Rescheduled && $followUp->relationLoaded('rescheduledTo') && $followUp->rescheduledTo)
    <div class="small text-muted">→ <a href="{{ route('follow-ups.show', $followUp->rescheduledTo) }}">{{ format_date($followUp->rescheduledTo->follow_up_date) }}</a></div>
@endif
@if ($followUp->contact_mode && $followUp->status->isOpen())
    <div class="small text-muted"><i class="bi bi-telephone-outbound me-1"></i>{{ $followUp->contact_mode->label() }} · {{ $followUp->contacted_at->format('d-m h:i A') }}</div>
@endif
@if ($followUp->status === \App\Enums\FollowUpStatus::Completed && $followUp->relationLoaded('appointment') && $followUp->appointment)
    <div class="small text-muted"><a href="{{ route('appointments.show', $followUp->appointment) }}"><i class="bi bi-calendar-check me-1"></i>{{ __('Booked :v1', ['v1' => format_date($followUp->appointment->appointment_date)]) }}</a></div>
@endif
