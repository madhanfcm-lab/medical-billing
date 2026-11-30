@extends('layouts.app')
@section('title', __('Website FAQ'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.settings') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('FAQ') }}</li>@endsection
@section('content')
@include('platform.website._nav')
<form method="post" action="{{ route('platform.website.faqs.save') }}">
    @csrf @method('PUT')
    <div id="rows">
        @foreach ($faqs as $i => $f)
            @include('platform.website._faq-row', ['i' => $i, 'f' => $f])
        @endforeach
    </div>
    <template id="tpl">@include('platform.website._faq-row', ['i' => '__I__', 'f' => null])</template>
    <div class="d-flex gap-2"><button type="button" class="btn btn-outline-secondary" id="add"><i class="bi bi-plus-lg me-1"></i>{{ __('Add question') }}</button><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save FAQ') }}</button></div>
    <p class="text-muted small mt-2">{{ __('Rows are shown in this order. Clear a question to remove it. Unticked rows are saved but hidden from the website.') }}</p>
</form>
@endsection
@push('scripts')
<script>
(function () {
    var n = {{ $faqs->count() }};
    document.getElementById('add').addEventListener('click', function () {
        var html = document.getElementById('tpl').innerHTML.replace(/__I__/g, n++);
        document.getElementById('rows').insertAdjacentHTML('beforeend', html);
    });
    document.getElementById('rows').addEventListener('click', function (e) {
        var b = e.target.closest('[data-remove]'); if (b) { var card = b.closest('.faq-row'); card.querySelectorAll('input[type=text],textarea').forEach(function (x) { x.value = ''; }); card.style.display = 'none'; }
    });
})();
</script>
@endpush
