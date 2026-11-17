<div class="modal fade" id="contactFuModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
    <form method="POST" id="contactFuForm" class="modal-content" novalidate data-loading-form>
        @csrf
        <div class="modal-header"><h5 class="modal-title">{{ __('Log a contact') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-3">
            <div class="col-12 text-muted small">{{ __('Record that') }} <strong id="contactFuName">{{ __('the patient') }}</strong> {{ __('was contacted about this follow-up.') }}</div>
            <div class="col-12">
                <label class="form-label">{{ __('How?') }} <span class="text-danger">*</span></label>
                <div class="d-flex flex-wrap gap-2">
                    @foreach (\App\Enums\ConfirmationMode::cases() as $i => $m)
                        <input type="radio" class="btn-check" name="via" id="fu_via_{{ $m->value }}" value="{{ $m->value }}" required @checked($i === 0)>
                        <label class="btn btn-outline-primary btn-sm" for="fu_via_{{ $m->value }}">{{ $m->label() }}</label>
                    @endforeach
                </div>
            </div>
            <div class="col-12"><label class="form-label" for="fuContactNote">{{ __('What happened?') }}</label>
                <input name="note" id="fuContactNote" maxlength="255" class="form-control" placeholder="{{ __('Optional, e.g. will come on Saturday, did not pick up') }}"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Close') }}</button><button class="btn btn-primary"><i class="bi bi-telephone-outbound me-1"></i>{{ __('Save') }}</button></div>
    </form>
</div></div>
@push('scripts')
<script>
$(document).on('click', '.js-contact-fu', function () {
    $('#contactFuForm').attr('action', $(this).data('url')).find('#fuContactNote').val('');
    $('#contactFuName').text($(this).data('name'));
    new bootstrap.Modal('#contactFuModal').show();
});
</script>
@endpush
