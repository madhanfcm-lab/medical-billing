<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.10.8/dist/sweetalert2.all.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/flatpickr/4.6.13/flatpickr.min.js"></script>
@include('partials.i18n-js')
<script src="{{ asset('js/theme.js').'?v='.@filemtime(public_path('js/theme.js')) }}"></script>
<script src="{{ asset('js/app.js').'?v='.@filemtime(public_path('js/app.js')) }}"></script>
@foreach (glob(public_path('js/modules/*.js')) ?: [] as $moduleJs)
<script src="{{ asset('js/modules/'.basename($moduleJs)).'?v='.@filemtime($moduleJs) }}"></script>
@endforeach
