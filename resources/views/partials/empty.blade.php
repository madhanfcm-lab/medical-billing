{{-- Optional: 'actionUrl' + 'actionLabel' add a clear next step under the message. --}}
<div class="empty-state">
    <i class="bi {{ $icon ?? 'bi-inbox' }}"></i>
    <p class="mb-0">{{ $text ?? 'Nothing here yet.' }}</p>
    @if (! empty($actionUrl) && ! empty($actionLabel))<a href="{{ $actionUrl }}" class="btn btn-sm btn-outline-primary empty-action">{{ $actionLabel }}</a>@endif
</div>
