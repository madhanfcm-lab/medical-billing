@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-octagon me-1"></i>{{ __('Nothing was saved. Please fix the following:') }}</div>
        <ul class="mb-0 ps-3">@foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
