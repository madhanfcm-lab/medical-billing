{{--
    One template field as a form control. Params: $field (definition), $name (form name), $id, $value (current value), $error (message or null),
    optional $label (override) and $bare (true: no label, for table cells).
--}}
@php
    $type = $field['type'] ?? 'text';
    $label = $label ?? $field['label'];
    $bare = $bare ?? false;
    $unit = $field['unit'] ?? null;
    $isInvalid = filled($error ?? null);
    $attrs = [];
    if (isset($field['min'])) $attrs['min'] = $field['min'];
    if (isset($field['max'])) $attrs['max'] = $field['max'];
    if (! empty($field['placeholder'])) $attrs['placeholder'] = $field['placeholder'];
@endphp
@if (! $bare)
    <label for="{{ $id }}" class="form-label mb-1">{{ __($label) }}@if (! empty($field['required'])) <span class="text-danger" title="{{ __('Required to finalize') }}">*</span>@endif</label>
@endif
@if ($type === 'textarea')
    <textarea name="{{ $name }}" id="{{ $id }}" rows="{{ $field['rows_visible'] ?? 3 }}" maxlength="{{ $field['maxlength'] ?? 5000 }}" data-cons-grow
              class="form-control @if ($isInvalid) is-invalid @endif" @if (! empty($attrs['placeholder'])) placeholder="{{ $attrs['placeholder'] }}" @endif>{{ $value }}</textarea>
    @if (! empty($field['quick']) && ! $bare)
        <div class="d-flex flex-wrap gap-1 mt-1" data-cons-quick-for="{{ $id }}" aria-label="{{ __('Quick picks') }}">
            @foreach ($field['quick'] as $q)<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" data-cons-quick="{{ __($q) }}">{{ __($q) }}</button>@endforeach
        </div>
    @endif
@elseif ($type === 'select')
    <select name="{{ $name }}" id="{{ $id }}" class="form-select @if ($isInvalid) is-invalid @endif">
        <option value="">—</option>
        @foreach ($field['options'] as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected((string) $value === (string) $optValue)>{{ __($optLabel) }}</option>
        @endforeach
    </select>
@elseif ($type === 'date')
    <input type="date" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" class="form-control @if ($isInvalid) is-invalid @endif"
           @if (($field['default'] ?? null) === 'today') data-cons-default-today @endif
           @if (($field['min_date'] ?? null) === 'today') min="{{ today()->toDateString() }}" @endif
           @if (($field['max_date'] ?? null) === 'today') max="{{ today()->toDateString() }}" @endif>
@elseif ($type === 'computed')
    <div class="input-group">
        <input type="text" id="{{ $id }}" value="{{ $value }}" class="form-control" readonly tabindex="-1" data-cons-computed="{{ $field['computed'] ?? '' }}" aria-label="{{ __($label) }}">
        @if ($unit)<span class="input-group-text">{{ $unit }}</span>@endif
    </div>
    <div class="form-text consultation-bmi-note" data-cons-computed-note="{{ $field['key'] }}"></div>
@elseif ($type === 'integer' || $type === 'number')
    <div class="input-group">
        <input type="number" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" inputmode="{{ $type === 'integer' ? 'numeric' : 'decimal' }}"
               step="{{ $type === 'integer' ? 1 : ($field['step'] ?? 'any') }}"
               @foreach (['min', 'max', 'placeholder'] as $a) @if (isset($attrs[$a])) {{ $a }}="{{ $attrs[$a] }}" @endif @endforeach
               class="form-control @if ($isInvalid) is-invalid @endif">
        @if ($unit)<span class="input-group-text">{{ $unit }}</span>@endif
    </div>
@else
    <input type="text" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" maxlength="{{ $field['maxlength'] ?? 255 }}"
           class="form-control @if ($isInvalid) is-invalid @endif" @if (! empty($attrs['placeholder'])) placeholder="{{ $attrs['placeholder'] }}" @endif>
@endif
@if ($isInvalid)<div class="invalid-feedback d-block">{{ $error }}</div>@endif
@if (! $bare && ! empty($field['help']) && ! $isInvalid)<div class="form-text">{{ __($field['help']) }}</div>@endif
