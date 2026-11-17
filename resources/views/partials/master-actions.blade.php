@if (!empty($schedule))<a href="{{ $schedule }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Working hours and leave') }}"><i class="bi bi-clock"></i></a>
@endif
<a href="{{ $edit }}" class="btn btn-sm btn-outline-primary" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
<button type="button" class="btn btn-sm btn-outline-danger js-action" title="{{ __('Delete') }}"
        data-url="{{ $delete }}" data-method="DELETE"
        data-title="Delete {{ e($label) }}?" data-text="It will be hidden from lists. Existing records that use it are not affected.">
    <i class="bi bi-trash"></i>
</button>
