{{-- The tooth grid. $chart = per-tooth data (or [] in the picker). $primary = show the primary (milk) teeth section. --}}
@php use App\Support\DentalNotation; @endphp
@foreach ([false => 'Permanent teeth', true => 'Primary teeth'] as $isPrimary => $heading)
    @php $rows = DentalNotation::rows((bool) $isPrimary); @endphp
    <section class="dental-arch {{ $isPrimary ? 'dental-arch-primary' : '' }}" data-dental-arch="{{ $isPrimary ? 'primary' : 'permanent' }}" @if ($isPrimary && ! ($primary ?? false)) hidden @endif>
        <h3 class="dental-arch-title">{{ $heading }}</h3>
        <div class="dental-scroll">
            <div class="dental-jaw" role="group" aria-label="{{ $heading }}, upper jaw">
                <div class="dental-side-label">R</div>
                @foreach ($rows['upper'] as $i => $t)
                    @if ($i === count($rows['upper']) / 2)<div class="dental-midline" aria-hidden="true"></div>@endif
                    @include('dental._tooth', ['t' => (string) $t, 'info' => $chart[(string) $t] ?? null])
                @endforeach
                <div class="dental-side-label">L</div>
            </div>
            <div class="dental-bite" aria-hidden="true"></div>
            <div class="dental-jaw" role="group" aria-label="{{ $heading }}, lower jaw">
                <div class="dental-side-label">R</div>
                @foreach ($rows['lower'] as $i => $t)
                    @if ($i === count($rows['lower']) / 2)<div class="dental-midline" aria-hidden="true"></div>@endif
                    @include('dental._tooth', ['t' => (string) $t, 'info' => $chart[(string) $t] ?? null])
                @endforeach
                <div class="dental-side-label">L</div>
            </div>
        </div>
    </section>
@endforeach
