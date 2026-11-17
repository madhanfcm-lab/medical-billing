{{-- Tooth picker used by the plan form and the procedure dialogs: click teeth to select / unselect, then Done. --}}
<div class="modal fade" id="dentalPicker" tabindex="-1" aria-labelledby="dentalPickerTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="dentalPickerTitle">{{ __('Choose teeth') }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body" data-dental-picker>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="small text-muted">{{ __('Selected:') }} <strong id="dentalPickerList">{{ __('none') }}</strong></div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="dentalPickerPrimary">
                        <label class="form-check-label small" for="dentalPickerPrimary">{{ __('Show primary teeth') }}</label>
                    </div>
                </div>
                @include('dental._chart', ['chart' => [], 'primary' => false])
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" id="dentalPickerClear">{{ __('Clear') }}</button>
                <button type="button" class="btn btn-primary" id="dentalPickerDone">{{ __('Done') }}</button>
            </div>
        </div>
    </div>
</div>
