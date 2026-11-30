@php $field = fn ($k) => $errors->first('diagnoses.'.$i.'.'.$k); @endphp
<div class="row g-2 align-items-start mb-2" data-dx-row>
    <div class="col-12 col-md-5">
        <input type="text" name="diagnoses[{{ $i }}][diagnosis]" class="form-control form-control-sm @if ($i !== '__INDEX__' && $field('diagnosis')) is-invalid @endif" maxlength="255" data-dx-input placeholder="{{ __('Diagnosis') }}" aria-label="{{ __('Additional diagnosis') }}" autocomplete="off" value="{{ $row['diagnosis'] ?? '' }}">
        @if ($i !== '__INDEX__' && $field('diagnosis'))<div class="invalid-feedback">{{ $field('diagnosis') }}</div>@endif
    </div>
    <div class="col-6 col-md-2">
        <input type="text" name="diagnoses[{{ $i }}][code]" class="form-control form-control-sm @if ($i !== '__INDEX__' && $field('code')) is-invalid @endif" maxlength="30" placeholder="{{ __('Code') }}" aria-label="{{ __('Diagnosis code') }}" value="{{ $row['code'] ?? '' }}">
        @if ($i !== '__INDEX__' && $field('code'))<div class="invalid-feedback">{{ $field('code') }}</div>@endif
    </div>
    <div class="col-6 col-md-4"><input type="text" name="diagnoses[{{ $i }}][notes]" class="form-control form-control-sm" maxlength="1000" placeholder="{{ __('Notes') }}" aria-label="{{ __('Diagnosis notes') }}" value="{{ $row['notes'] ?? '' }}"></div>
    <div class="col-12 col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-dx-remove title="{{ __('Remove') }}" aria-label="{{ __('Remove diagnosis') }}"><i class="bi bi-trash"></i></button></div>
</div>
