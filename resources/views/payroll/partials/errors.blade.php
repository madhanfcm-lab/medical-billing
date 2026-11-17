@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong><i class="bi bi-exclamation-triangle me-1"></i>{{ __('That did not go through.') }}</strong>
        <ul class="mb-0 mt-1">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
