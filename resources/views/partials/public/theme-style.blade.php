{{-- The clinic's one brand accent colour (Settings > brand_accent), applied on top of the static tokens. Empty for the default accent. --}}
@php $__accentCss = app(\App\Services\BrandAccent::class)->css(); @endphp
@if ($__accentCss !== '')<style id="brand-accent">{!! $__accentCss !!}</style>@endif
