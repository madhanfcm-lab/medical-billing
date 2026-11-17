{{--
    The fields of one procedure. $n = input name prefix ('' for a single form, 'items[0][' ... ']' style handled by $field()).
    $item = existing DentalPlanItem or null; $uid makes ids unique; $services, $doctors, $priorities as in the controllers.
--}}
@php
    $uid = $uid ?? 'x';
    $field = fn (string $name) => $prefix === '' ? $name : $prefix.'['.$name.']';
    $oldKey = fn (string $name) => $prefix === '' ? $name : str_replace(['[', ']'], ['.', ''], $prefix).'.'.$name;
    $val = fn (string $name, $default = null) => old($oldKey($name), $item?->{$name} ?? $default);
    $teeth = $item?->teeth ?? ($teethDefault ?? []);
    $teeth = old($oldKey('teeth'), $teeth) ?: [];
    $billed = $item?->isBilled() ?? false;
@endphp
<div class="row g-2 dental-item-fields">
    <div class="col-md-6">
        <label class="form-label small mb-1" for="svc-{{ $uid }}">{{ __('Service') }} <span class="text-danger">*</span></label>
        <select name="{{ $field('service_id') }}" id="svc-{{ $uid }}" class="form-select form-select-sm dental-service" required @disabled($billed)>
            <option value="">{{ __('Select…') }}</option>
            @foreach ($services->groupBy(fn ($s) => $s->category->label()) as $group => $list)
                <optgroup label="{{ $group }}">
                    @foreach ($list as $s)<option value="{{ $s->id }}" data-price="{{ $s->default_price }}" data-name="{{ $s->name }}" @selected((string) $val('service_id') === (string) $s->id)>{{ $s->name }} · {{ money($s->default_price) }}</option>@endforeach
                </optgroup>
            @endforeach
        </select>
        @if ($billed)<input type="hidden" name="{{ $field('service_id') }}" value="{{ $item->service_id }}">@endif
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="desc-{{ $uid }}">{{ __('Description') }}</label>
        <input name="{{ $field('description') }}" id="desc-{{ $uid }}" maxlength="255" class="form-control form-control-sm dental-desc" value="{{ $val('description') }}" placeholder="{{ __('e.g. Composite filling, distal') }}">
    </div>
    <div class="col-12 dental-teeth-field">
        <span class="form-label small d-block mb-1">{{ __('Teeth') }}</span>
        <span class="dental-teeth-chips">@foreach ($teeth as $t)<span class="badge bg-primary me-1">{{ $t }}<input type="hidden" name="{{ $field('teeth') }}[]" value="{{ $t }}"></span>@endforeach</span>
        <button type="button" class="btn btn-sm btn-outline-secondary dental-pick-teeth" data-teeth-name="{{ $field('teeth') }}[]"><i class="bi bi-grid-3x2-gap me-1"></i>{{ __('Choose teeth') }}</button>
        <span class="small text-muted ms-1">{{ __('optional: leave empty for whole-mouth work such as scaling') }}</span>
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="price-{{ $uid }}">{{ __('Price (₹)') }} <span class="text-danger">*</span></label>
        <input type="number" step="0.01" min="0" max="9999999.99" name="{{ $field('estimated_price') }}" id="price-{{ $uid }}" class="form-control form-control-sm dental-price" value="{{ $val('estimated_price') }}" required @readonly($billed)>
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="disc-{{ $uid }}">{{ __('Discount (₹)') }}</label>
        <input type="number" step="0.01" min="0" max="9999999.99" name="{{ $field('discount_amount') }}" id="disc-{{ $uid }}" class="form-control form-control-sm" value="{{ $val('discount_amount', 0) }}" @readonly($billed)>
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="prio-{{ $uid }}">{{ __('Priority') }}</label>
        <select name="{{ $field('priority') }}" id="prio-{{ $uid }}" class="form-select form-select-sm">
            @foreach ($priorities as $p)<option value="{{ $p->value }}" @selected((string) ($val('priority') instanceof \App\Enums\DentalPriority ? $val('priority')->value : ($val('priority') ?? 'normal')) === $p->value)>{{ $p->label() }}</option>@endforeach
        </select>
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="date-{{ $uid }}">{{ __('Planned date') }}</label>
        <input type="date" name="{{ $field('planned_date') }}" id="date-{{ $uid }}" class="form-control form-control-sm" value="{{ $val('planned_date') instanceof \Carbon\CarbonInterface ? $val('planned_date')->toDateString() : $val('planned_date') }}">
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="doc-{{ $uid }}">{{ __('Responsible doctor') }}</label>
        <select name="{{ $field('doctor_id') }}" id="doc-{{ $uid }}" class="form-select form-select-sm"><option value="">{{ __('Same as plan') }}</option>
            @foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((string) $val('doctor_id') === (string) $d->id)>{{ $d->name }}</option>@endforeach</select>
    </div>
    @if (! $item)
        <div class="col-md-6 d-flex align-items-end">
            <div class="form-check"><input class="form-check-input" type="checkbox" name="{{ $field('status') }}" value="planned" id="appr-{{ $uid }}" @checked($val('status') === 'planned')>
                <label class="form-check-label small" for="appr-{{ $uid }}">{{ __('Patient has approved this (planned). Otherwise it stays pending approval.') }}</label></div>
        </div>
    @endif
</div>
