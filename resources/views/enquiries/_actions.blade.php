<a href="{{ \App\Support\Whatsapp::link($enquiry->phone, 'Hello '.$enquiry->name.', thank you for your enquiry. When would be a good time for you to visit?') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" title="{{ __('WhatsApp') }}"><i class="bi bi-whatsapp"></i></a>
<a href="tel:+91{{ $enquiry->phone }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Call') }}"><i class="bi bi-telephone"></i></a>
@can('enquiries.manage')
    @if ($enquiry->status->isOpen())
        <form method="POST" action="{{ route('enquiries.book', $enquiry) }}" class="d-inline" data-book-enquiry>@csrf<button class="btn btn-sm btn-primary" title="{{ __('Book an appointment') }}"><i class="bi bi-calendar-plus me-1"></i>{{ __('Book') }}</button></form>
    @endif
@endcan
