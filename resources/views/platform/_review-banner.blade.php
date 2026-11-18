{{-- "N clinics need specialty review": for the platform owner. Include anywhere a super admin lands:
     @include('platform._review-banner') --}}
@php $needReview = auth()->user()?->can('platform') ? app(\App\Services\SpecialtyService::class)->pendingReviewCount() : 0; @endphp
@if ($needReview > 0)
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert" id="specialty-review-banner">
        <span><i class="bi bi-clipboard2-check me-1"></i>{{ trans_choice(':n clinic needs specialty review|:n clinics need specialty review', $needReview, ['n' => $needReview]) }}</span>
        <a href="{{ route('platform.specialties.review') }}" class="btn btn-sm btn-warning">{{ __('Review now') }}</a>
    </div>
@endif
