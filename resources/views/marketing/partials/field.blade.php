@php
    $id = 'f-'.$name.($suffix ?? '');
    $value = old($name, $default ?? '');
@endphp
<div class="field @isset($wide) wide @endisset">
    <label for="{{ $id }}">{{ $label }}@if (! empty($required)) <span class="req" aria-hidden="true">*</span>@endif</label>
    @if (($type ?? 'text') === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows ?? 5 }}" @if (! empty($required)) required @endif maxlength="3000" @error($name) aria-invalid="true" aria-describedby="{{ $id }}-e" @enderror>{{ $value }}</textarea>
    @elseif (($type ?? 'text') === 'select')
        <select id="{{ $id }}" name="{{ $name }}" @if (! empty($required)) required @endif @error($name) aria-invalid="true" aria-describedby="{{ $id }}-e" @enderror>
            @foreach ($options as $k => $l)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $l }}</option>@endforeach
        </select>
    @else
        <input id="{{ $id }}" type="{{ $type ?? 'text' }}" name="{{ $name }}" value="{{ $value }}" @if (! empty($required)) required @endif @isset($auto) autocomplete="{{ $auto }}" @endisset @isset($min) min="{{ $min }}" @endisset maxlength="190" @error($name) aria-invalid="true" aria-describedby="{{ $id }}-e" @enderror>
    @endif
    @error($name)<p class="err" id="{{ $id }}-e">{{ $message }}</p>@enderror
</div>
