{{-- Phase 9: language data for the browser scripts. English adds only the t() helper and changes nothing. --}}
@php $i18nLocale = \App\Support\Locales::current(); @endphp
<script>
window.I18N = {
    locale: @json($i18nLocale),
    fullcalendar: @json(\App\Support\Locales::info()['fullcalendar'] ?? 'en'),
    @if ($i18nLocale !== 'en')
    dt: @json(trans('ui.datatables')),
    js: @json(trans('ui.js')),
    select2: @json(trans('ui.select2')),
    @else
    dt: null, js: {}, select2: null,
    @endif
};
/** Translate a script string; anything not in the dictionary stays as written (English). */
window.t = function (s) { return (window.I18N.js && Object.prototype.hasOwnProperty.call(window.I18N.js, s)) ? window.I18N.js[s] : s; };
if (window.I18N.dt && window.jQuery && jQuery.fn.dataTable) { jQuery.extend(true, jQuery.fn.dataTable.defaults, { language: window.I18N.dt }); }
if (window.I18N.select2 && window.jQuery && jQuery.fn.select2) {
    var s2 = {}; Object.keys(window.I18N.select2).forEach(function (k) { var v = window.I18N.select2[k]; s2[k] = function () { return v; }; });
    jQuery.fn.select2.defaults.set('language', s2);
}
</script>
