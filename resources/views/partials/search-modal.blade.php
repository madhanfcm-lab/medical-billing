{{-- Search patients from any page: the top-bar box opens this pop-up; results show here with quick actions. --}}
@php $u = auth()->user(); @endphp
<div class="modal fade" id="globalSearchModal" tabindex="-1" aria-labelledby="gsTitle" aria-hidden="true"
     data-url="{{ route('patients.search') }}" data-profile="{{ route('patients.show', ['patient' => '__ID__']) }}"
     data-register="{{ Route::has('patients.create') && $u->can('patients.manage') ? route('patients.create') : '' }}"
     data-bill="{{ $u->can('invoices.create') ? route('invoices.create', ['patient' => '__ID__']) : '' }}" data-can-appt="{{ $u->can('appointments.manage') ? 1 : 0 }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header gs-head"><h2 class="visually-hidden" id="gsTitle">{{ __('Search patients') }}</h2>
            <i class="bi bi-search text-muted fs-5"></i>
            <input id="gsInput" type="search" class="form-control form-control-lg border-0 shadow-none" placeholder="{{ __('Search patients: name, phone or ID') }}" autocomplete="off" aria-label="{{ __('Search patients: name, phone or ID') }}">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body p-0">
            <div id="gsResults" class="list-group list-group-flush" role="listbox" aria-label="{{ __('Patients') }}"></div>
            <div id="gsStatus" class="text-center text-muted p-4 small"></div>
            <div id="gsMore" class="text-center p-2 d-none"><button type="button" class="btn btn-sm btn-light">{{ __('Show more patients') }}</button></div>
        </div>
        <div class="modal-footer justify-content-between small text-muted"><span><kbd>↑</kbd> <kbd>↓</kbd> {{ __('move ·') }} <kbd>{{ __('Enter') }}</kbd> {{ __('open ·') }} <kbd>{{ __('Esc') }}</kbd> {{ __('close') }}</span><span id="gsRegister"></span></div>
    </div></div>
</div>
