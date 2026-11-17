@php $err = fn ($f) => $errors->first("lines.$i.$f"); @endphp
<div class="inventory-line row g-2 align-items-start py-2">
    <div class="col-12 col-md-{{ $cost ? 4 : 6 }}">
        <label class="form-label small mb-1">{{ __('Item') }}</label>
        <select name="lines[{{ $i }}][item_id]" class="form-select inventory-line-item @if($err('item_id')) is-invalid @endif" required>
            <option value="">{{ __('Select item…') }}</option>
            @foreach ($items as $it)
                <option value="{{ $it->id }}" data-unit="{{ $it->unit }}" data-cost="{{ $it->cost_price }}" data-batch="{{ $it->track_batches ? 1 : 0 }}" data-expiry="{{ $it->track_expiry ? 1 : 0 }}"
                    @if ($available !== null) data-available="{{ \App\Support\InventoryQty::show($available[$it->id] ?? 0) }}" @endif
                    @selected((string) ($line['item_id'] ?? '') === (string) $it->id)>{{ $it->name }} ({{ $it->sku }})</option>
            @endforeach
        </select>
        <div class="inventory-line-available"></div>
        <div class="invalid-feedback">{{ $err('item_id') }}</div>
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label small mb-1">{{ __('Quantity') }}</label>
        <div class="input-group">
            <input type="number" step="0.001" min="0.001" max="999999.999" name="lines[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? '' }}" class="form-control inventory-line-qty @if($err('quantity')) is-invalid @endif" required>
            <span class="input-group-text inventory-line-unit"></span>
        </div>
        <div class="invalid-feedback d-block">{{ $err('quantity') }}</div>
    </div>
    @if ($cost)
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1">{{ __('Cost per unit (₹)') }}</label>
            <input type="number" step="0.01" min="0" max="9999999.99" name="lines[{{ $i }}][unit_cost]" value="{{ $line['unit_cost'] ?? '' }}" class="form-control inventory-line-cost @if($err('unit_cost')) is-invalid @endif" required>
            <div class="invalid-feedback">{{ $err('unit_cost') }}</div>
        </div>
    @endif
    @if ($lot)
        <div class="col-6 col-md-2 inventory-lot-batch d-none">
            <label class="form-label small mb-1">{{ __('Batch no.') }}</label>
            <input type="text" maxlength="60" name="lines[{{ $i }}][batch_no]" value="{{ $line['batch_no'] ?? '' }}" class="form-control @if($err('batch_no')) is-invalid @endif">
            <div class="invalid-feedback">{{ $err('batch_no') }}</div>
        </div>
        <div class="col-6 col-md-2 inventory-lot-expiry d-none">
            <label class="form-label small mb-1">{{ __('Expiry date') }}</label>
            <input type="date" name="lines[{{ $i }}][expiry_date]" value="{{ $line['expiry_date'] ?? '' }}" class="form-control @if($err('expiry_date')) is-invalid @endif">
            <div class="invalid-feedback">{{ $err('expiry_date') }}</div>
        </div>
    @endif
    <div class="col-auto ms-auto align-self-end">
        <button type="button" class="btn btn-outline-danger inventory-line-remove" title="{{ __('Remove this line') }}" aria-label="{{ __('Remove this line') }}"><i class="bi bi-x-lg"></i></button>
    </div>
</div>
