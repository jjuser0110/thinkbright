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
      // A search box in the filter row above the card (x-filter-row) replaces DataTables' own box;
      // the "Showing x to y of z entries" line and the pages go in one footer row under the table.
      var $search = $('[data-dt-search="' + @json($table) + '"]');
      var dom = $search.length ? "<'tb-dt-body't><'tb-table-foot'ip>" : "f<'tb-dt-body't><'tb-table-foot'ip>";
      var api = $table.DataTable(Object.assign({ lengthChange: false, autoWidth: false, pageLength: 25, dom: dom }, options, { language: language }));
      $search.on('input search', function () { api.search(this.value).draw(); });
    });
  </script>
@endpush
