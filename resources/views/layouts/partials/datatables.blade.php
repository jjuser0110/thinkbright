{{-- Usage: @include('layouts.partials.datatables', ['table' => '#my-table', 'options' => ['order' => [[0, 'asc']]]]) --}}
@push('styles')
  <link rel="stylesheet" href="{{ asset('plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
@endpush
@push('scripts')
  <script src="{{ asset('plugins/datatables/jquery.dataTables.min.js') }}"></script>
  <script src="{{ asset('plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
  <script>
    $(function () {
      var options = @json($options ?? (object) []);
      // A page's own language texts are added to the defaults, not swapped for them, so the search hint and empty message stay.
      var language = Object.assign({ search: '', searchPlaceholder: @json(__('Search...')), emptyTable: @json(__('No records yet.')), zeroRecords: @json(__('No matching records found')) }, options.language || {});
      var $table = $(@json($table));
      // Wide tables scroll sideways inside their card on small screens instead of stretching the page.
      $table.each(function () {
        if (! $(this).closest('.table-responsive, .tb-table-wrap').length) { $(this).wrap('<div class="tb-table-wrap"></div>'); }
      });
      $table.DataTable(Object.assign({ lengthChange: false, autoWidth: false, pageLength: 25 }, options, { language: language }));
    });
  </script>
@endpush
