<div class="card mb-2 faq-row"><div class="card-body">
    <input type="hidden" name="rows[{{ $i }}][id]" value="{{ $f?->id }}">
    <div class="row g-2">
        <div class="col-md-11"><label class="form-label small" for="q{{ $i }}">{{ __('Question') }}</label><input id="q{{ $i }}" type="text" name="rows[{{ $i }}][question]" class="form-control" maxlength="255" value="{{ old('rows.'.$i.'.question', $f?->question) }}"></div>
        <div class="col-md-1 d-flex align-items-end"><button type="button" class="btn btn-outline-danger btn-sm w-100" data-remove title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><i class="bi bi-trash"></i></button></div>
        <div class="col-12"><label class="form-label small" for="a{{ $i }}">{{ __('Answer') }}</label><textarea id="a{{ $i }}" name="rows[{{ $i }}][answer]" rows="2" class="form-control" maxlength="3000">{{ old('rows.'.$i.'.answer', $f?->answer) }}</textarea></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="p{{ $i }}" name="rows[{{ $i }}][published]" value="1" @checked($f ? $f->published : true)><label class="form-check-label small" for="p{{ $i }}">{{ __('Show on the website') }}</label></div></div>
    </div>
</div></div>
