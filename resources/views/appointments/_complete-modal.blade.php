{{-- "Close without a consultation": an exception for the doctor it is with or a clinic administrator. The reason is required and audited. --}}
<div class="modal fade" id="completeApptModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog">
    <form method="POST" id="completeApptForm" class="modal-content" novalidate data-loading-form>
        @csrf
        <div class="modal-header"><h5 class="modal-title">{{ __('Close without a consultation') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body">
            <div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Normally an appointment completes when the doctor finalizes the consultation. Use this only when no consultation will be written for this visit.') }}</div>
            <div class="text-muted small mb-2">{{ __('Close the appointment of') }} <strong id="completeApptName">{{ __('the patient') }}</strong>?</div>
            <label class="form-label" for="completeReason">{{ __('Reason') }} <span class="text-danger">*</span></label>
            <input name="reason" id="completeReason" required minlength="5" maxlength="255" class="form-control" placeholder="{{ __('e.g. Procedure only, recorded in the dental chart') }}">
            <div class="form-text">{{ __('The reason and your name are kept in the audit log.') }}</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Keep it open') }}</button><button class="btn btn-warning">{{ __('Close without consultation') }}</button></div>
    </form>
</div></div>
@push('scripts')
<script>
$(document).on('click', '.js-complete-override', function () {
    $('#completeApptForm').attr('action', $(this).data('url'));
    $('#completeApptName').text($(this).data('name') || @json(__('the patient')));
    $('#completeReason').val('');
    bootstrap.Modal.getOrCreateInstance(document.getElementById('completeApptModal')).show();
});
</script>
@endpush
