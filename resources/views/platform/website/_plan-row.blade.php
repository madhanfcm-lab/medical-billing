<div class="card mb-2 plan-row"><div class="card-body">
    <input type="hidden" name="rows[{{ $i }}][id]" value="{{ $p?->id }}">
    <div class="row g-2">
        <div class="col-md-3"><label class="form-label small" for="n{{ $i }}">{{ __('Plan name') }}</label><input id="n{{ $i }}" type="text" name="rows[{{ $i }}][name]" class="form-control" maxlength="100" value="{{ old('rows.'.$i.'.name', $p?->name) }}"></div>
        <div class="col-md-2"><label class="form-label small" for="pr{{ $i }}">{{ __('Price text') }}</label><input id="pr{{ $i }}" type="text" name="rows[{{ $i }}][price]" class="form-control" maxlength="60" placeholder="₹999 or Custom" value="{{ old('rows.'.$i.'.price', $p?->price) }}"></div>
        <div class="col-md-3"><label class="form-label small" for="pe{{ $i }}">{{ __('Per') }}</label><input id="pe{{ $i }}" type="text" name="rows[{{ $i }}][period]" class="form-control" maxlength="80" value="{{ old('rows.'.$i.'.period', $p?->period) }}"></div>
        <div class="col-md-2"><label class="form-label small" for="da{{ $i }}">{{ __('Demo amount (₹)') }}</label><input id="da{{ $i }}" type="number" min="0" name="rows[{{ $i }}][demo_amount]" class="form-control" value="{{ old('rows.'.$i.'.demo_amount', $p?->demo_amount ?? 0) }}"></div>
        <div class="col-md-2 d-flex align-items-end"><button type="button" class="btn btn-outline-danger btn-sm w-100" data-remove><i class="bi bi-trash me-1"></i>{{ __('Remove') }}</button></div>
        <div class="col-12"><label class="form-label small" for="de{{ $i }}">{{ __('Short description') }}</label><input id="de{{ $i }}" type="text" name="rows[{{ $i }}][description]" class="form-control" maxlength="255" value="{{ old('rows.'.$i.'.description', $p?->description) }}"></div>
        <div class="col-12"><label class="form-label small" for="fe{{ $i }}">{{ __('Features (one per line)') }}</label><textarea id="fe{{ $i }}" name="rows[{{ $i }}][features]" rows="4" class="form-control">{{ old('rows.'.$i.'.features', implode("\n", (array) $p?->features)) }}</textarea></div>
        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="radio" name="highlight" value="{{ $i }}" id="hl{{ $i }}" @checked($p?->highlight)><label class="form-check-label small" for="hl{{ $i }}">{{ __('Highlight as recommended') }}</label></div></div>
        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="rows[{{ $i }}][published]" value="1" id="pu{{ $i }}" @checked($p ? $p->published : true)><label class="form-check-label small" for="pu{{ $i }}">{{ __('Show on the website') }}</label></div></div>
    </div>
</div></div>
