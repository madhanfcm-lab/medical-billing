{{-- One line of a repeating "rows" field. Params: $item (the rows field), $index (number or the __INDEX__ placeholder), $row (values). --}}
@php $rowFields = $item['rows']; $cols = count($rowFields); @endphp
<div class="consultation-row" data-cons-row>
    <div class="consultation-row-grid" style="--cons-cols: {{ $cols }}">
        @foreach ($rowFields as $sub)
            @php $val = old('data.'.$item['key'].'.'.$index.'.'.$sub['key'], $row[$sub['key']] ?? ''); @endphp
            <div>
                <label class="form-label mb-0 small text-muted" for="f-{{ $item['key'] }}-{{ $index }}-{{ $sub['key'] }}">{{ __($sub['label']) }}@if (! empty($sub['required'])) <span class="text-danger">*</span>@endif</label>
                @include('consultations._field', ['field' => $sub, 'bare' => true, 'name' => 'data['.$item['key'].']['.$index.']['.$sub['key'].']',
                    'id' => 'f-'.$item['key'].'-'.$index.'-'.$sub['key'], 'value' => $val, 'error' => $errors->first('data.'.$item['key'].'.'.$index.'.'.$sub['key'])])
            </div>
        @endforeach
        <div class="consultation-row-remove"><button type="button" class="btn btn-sm btn-light text-danger" data-cons-remove-row title="{{ __('Remove line') }}" aria-label="{{ __('Remove line') }}"><i class="bi bi-x-lg"></i></button></div>
    </div>
</div>
