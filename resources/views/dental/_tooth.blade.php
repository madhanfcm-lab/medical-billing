{{-- One tooth: a button holding an SVG. $t = FDI number (string); $info = chart data of this tooth (null in the picker). --}}
@php
    use App\Support\DentalNotation;
    $shape = DentalNotation::shape($t);
    $upper = DentalNotation::isUpper($t);
    $fill = $info['color'] ?? '#ffffff';
    $absent = $info['absent'] ?? false;
    $crown = [
        'incisor' => 'M11 28 H29 V49 Q29 56 20 56 Q11 56 11 49 Z',
        'canine' => 'M10 28 H30 V45 L20 58 L10 45 Z',
        'premolar' => 'M8 28 H32 V48 Q32 56 20 56 Q8 56 8 48 Z',
        'molar' => 'M3 28 H37 V48 Q37 57 29 57 Q20 51 11 57 Q3 57 3 48 Z',
    ][$shape];
    $roots = [
        'incisor' => ['M15 28 Q18 6 20 3 Q22 6 25 28 Z'],
        'canine' => ['M14 28 Q18 4 20 1 Q22 4 26 28 Z'],
        'premolar' => ['M13 28 Q16 8 20 4 Q24 8 27 28 Z'],
        'molar' => ['M6 28 Q6 10 9 5 Q14 14 15 28 Z', 'M25 28 Q26 14 31 5 Q34 10 34 28 Z', 'M16 28 Q19 12 20 9 Q21 12 24 28 Z'],
    ][$shape];
    $name = DentalNotation::name($t);
    $aria = $name.($info && $info['condition_label'] ? ', '.$info['condition_label'] : '');
@endphp
<button type="button" class="dental-tooth {{ $absent ? 'is-absent' : '' }} {{ $upper ? 'is-upper' : 'is-lower' }}" data-tooth="{{ $t }}" aria-pressed="false" aria-label="{{ $aria }}" title="{{ $name }}">
    @if (! $upper)<span class="dental-tooth-num">{{ $t }}</span>@endif
    <svg viewBox="0 0 40 60" width="40" height="60" aria-hidden="true" focusable="false">
        <g @if (! $upper) transform="translate(0,60) scale(1,-1)" @endif>
            @foreach ($roots as $r)<path d="{{ $r }}" class="dental-root"/>@endforeach
            <path d="{{ $crown }}" class="dental-crown" style="fill: {{ $fill }}"/>
        </g>
        @if ($absent)<path d="M8 12 L32 48 M32 12 L8 48" class="dental-cross"/>@endif
    </svg>
    @if ($upper)<span class="dental-tooth-num">{{ $t }}</span>@endif
    @if ($info && ($info['planned'] > 0 || $info['done'] > 0))
        <span class="dental-marks" aria-hidden="true">@if ($info['planned'] > 0)<i class="dental-dot dental-dot-plan"></i>@endif @if ($info['done'] > 0)<i class="dental-dot dental-dot-done"></i>@endif</span>
    @endif
</button>
