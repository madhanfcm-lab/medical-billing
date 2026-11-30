@extends('layouts.app')
@section('title', __('Website pricing'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.settings') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Pricing') }}</li>@endsection
@section('content')
@include('platform.website._nav')
<div class="alert alert-info"><i class="bi bi-info-circle me-1"></i>{{ __('These are indicative sample plans shown on the website. They are not real subscription plans and never create a subscription or invoice. "Demo amount" is the number (in rupees) shown in the demonstration checkout; 0 means the plan has no demo checkout.') }}</div>
<form method="post" action="{{ route('platform.website.plans.save') }}">
    @csrf @method('PUT')
    <div id="rows">
        @foreach ($plans as $i => $p)
            @include('platform.website._plan-row', ['i' => $i, 'p' => $p])
        @endforeach
    </div>
    <template id="tpl">@include('platform.website._plan-row', ['i' => '__I__', 'p' => null])</template>
    <div class="d-flex gap-2"><button type="button" class="btn btn-outline-secondary" id="add"><i class="bi bi-plus-lg me-1"></i>{{ __('Add plan') }}</button><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save pricing') }}</button></div>
</form>
@endsection
@push('scripts')
<script>
(function () {
    var n = {{ $plans->count() }};
    document.getElementById('add').addEventListener('click', function () { document.getElementById('rows').insertAdjacentHTML('beforeend', document.getElementById('tpl').innerHTML.replace(/__I__/g, n++)); });
    document.getElementById('rows').addEventListener('click', function (e) {
        var b = e.target.closest('[data-remove]'); if (b) { var c = b.closest('.plan-row'); c.querySelectorAll('input[type=text],input[type=number],textarea').forEach(function (x) { x.value = ''; }); c.style.display = 'none'; }
    });
})();
</script>
@endpush
