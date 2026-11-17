{{-- A page's form without the menus, for showing inside a pop-up (?modal=1). --}}
<div data-modal-title="@yield('title')">@yield('content')</div>
@stack('scripts')
