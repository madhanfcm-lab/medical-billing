{{-- One reversal pop-up per page; buttons with .payroll-reverse-btn (data-url, data-title, data-text) fill it in. --}}
<div class="modal fade" id="payrollReverseModal" tabindex="-1" aria-labelledby="payrollReverseTitle" aria-hidden="true"><div class="modal-dialog">
    <form class="modal-content" id="payrollReverseForm" method="POST" action="" novalidate>
        @csrf
        <div class="modal-header"><h5 class="modal-title" id="payrollReverseTitle">{{ __('Reverse payroll') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body">
            <p class="small text-muted" id="payrollReverseText"></p>
            <label class="form-label" for="payroll_reason">{{ __('Reason') }} <span class="text-danger">*</span></label>
            <textarea name="reason" id="payroll_reason" rows="3" maxlength="255" class="form-control" required placeholder="{{ __('Why is this being reversed? It is kept in the audit trail.') }}"></textarea>
            <div class="invalid-feedback">{{ __('Give a short reason (at least 5 characters).') }}</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-danger px-4"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Reverse') }}</button></div>
    </form>
</div></div>
