@extends('layouts.app')

@php
  $rm = fn ($v) => number_format((float) $v, 2);
  $collected = $account->sum(fn ($a) => (float) $a->total);
  $monthLabel = \Carbon\Carbon::parse($month_filter.'-01')->format('F Y');
@endphp

@push('styles')
<style>
  .tb-rc th, .tb-rc td { white-space: nowrap; vertical-align: middle; font-size: .8rem; padding: .45rem .6rem; }
  .tb-rc thead th { background: #f8f9fa; font-size: .7rem; text-transform: uppercase; letter-spacing: .02em; }
  .tb-rc td.num, .tb-rc th.num { text-align: right; }
  .tb-rc td.num.zero { color: #c0c4cc; }
  .tb-rc tfoot td { font-weight: 700; background: #fdf3fb; border-top: 2px solid #e9aede; }
  .tb-rc .total { font-weight: 700; }
  .tb-rc-items label { display: flex; justify-content: space-between; gap: 1rem; padding: .35rem .5rem; border-radius: .4rem; cursor: pointer; margin: 0; }
  .tb-rc-items label:hover { background: #f8e8f5; }
  [data-theme="dark"] .tb-rc thead th { background: #1f2333; }
  [data-theme="dark"] .tb-rc tfoot td { background: #2a2036; }
</style>
@endpush

@section('body')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
  <div>
    <h4 class="font-weight-bolder mb-0">{{ __('Receipt') }}</h4>
    <p class="text-sm text-secondary mb-0">{{ __('Students ticked Paid for :month. Print their receipt here.', ['month' => $monthLabel]) }}</p>
  </div>
  <form method="GET" class="d-flex gap-2">
    <input type="month" class="form-control form-control-sm" name="month_filter" value="{{ $month_filter ?? '' }}" onchange="this.form.submit()" aria-label="{{ __('Month') }}">
  </form>
</div>


<div class="card">
  <div class="card-body p-3">
    @if ($account->isEmpty())
      <p class="text-sm text-secondary mb-0">{{ __('Nobody has paid for this month yet. Tick "Paid" on the monthly bill when the money comes in.') }}</p>
    @else
    <div class="table-responsive">
      <table class="table table-hover tb-rc mb-0" id="example1">
        <thead>
          <tr>
            <th>{{ __('Name') }}</th>
            <th>{{ __('Month') }}</th>
            <th>{{ __('Year') }}</th>
            <th class="num">{{ __('Total (RM)') }}</th>
            <th>{{ __('Latest Print') }}</th>
            <th>{{ __('Print Count') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($account as $a)
            <tr>
              <td class="font-weight-bold">{{ $a->student->name ?? '' }}</td>
              <td>{{ $a->month->month_name ?? '' }}</td>
              <td>{{ $a->month->year ?? '' }}</td>
              <td class="num total">{{ $rm($a->total) }}</td>
              <td>{{ $a->print_record?->created_at?->format('d M Y, h:i A') ?? '-' }}</td>
              <td>{{ $a->print_records->count() }}</td>
              <td>
                <button type="button" class="btn btn-sm bg-gradient-primary mb-0 px-3" onclick='openModal(@json(collect($a->only(array_keys(\App\Http\Controllers\ReceiptController::ITEMS)))->put("id", $a->id)->put("name", $a->student->name ?? "")))'>
                  <i class="fa-solid fa-print me-1"></i>{{ __('Receipt') }}
                </button>
              </td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr>
            <td colspan="3">{{ __('Total collected') }}</td>
            <td class="num">{{ $rm($collected) }}</td>
            <td colspan="3"></td>
          </tr>
        </tfoot>
      </table>
    </div>
    @endif
  </div>
</div>

<div class="modal fade" id="exampleModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="exampleModalLabel">{{ __("Choose items for the receipt") }}</h5>
        <button type="button" class="btn-close text-dark" onclick="closeModal()" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="text-sm mb-2" id="rc-name"></p>
        <input type="text" name="account_id" id="account_id" hidden>
        <label class="d-flex align-items-center gap-2 text-sm mb-2"><input type="checkbox" class="tb-tick" onClick="toggle(this)" value="select_all"> {{ __('Select all') }}</label>
        <div class="tb-rc-items text-sm">
          @foreach (\App\Http\Controllers\ReceiptController::ITEMS as $f => $label)
            <label data-item="{{ $f }}">
              <span class="d-flex align-items-center gap-2"><input type="checkbox" class="tb-tick" name="selected_field[]" value="{{ $f }}"> {{ __($label) }}</span>
              <span class="text-secondary" data-amount></span>
            </label>
            @if ($f === 'extra')<input type="text" class="form-control form-control-sm mb-2" name="extra_desc" id="extra_desc" placeholder="{{ __('Extra description') }}">@endif
            @if ($f === 'extra_2')<input type="text" class="form-control form-control-sm mb-2" name="extra_desc_2" id="extra_desc_2" placeholder="{{ __('Extra 2 description') }}">@endif
          @endforeach
        </div>
        <div class="d-flex justify-content-between border-top mt-2 pt-2 text-sm font-weight-bold"><span>{{ __('Receipt total') }}</span><span id="rc-total">RM 0.00</span></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary mb-0" onclick="closeModal()">{{ __("Close") }}</button>
        <button type="button" class="btn bg-gradient-primary mb-0" onclick="openPDF()"><i class="fa-solid fa-print me-1"></i>{{ __("Print receipt") }}</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
    var current = {};
    function money(v) { return 'RM ' + (Math.round((parseFloat(v) || 0) * 100) / 100).toFixed(2); }

    // Open the item list with every item that has an amount already ticked.
    function openModal(data){
      current = data;
      document.getElementById("account_id").value = data.id;
      document.getElementById("rc-name").textContent = data.name;
      document.querySelectorAll('.tb-rc-items [data-item]').forEach(function (row) {
        var v = parseFloat(data[row.dataset.item]) || 0;
        row.querySelector('input').checked = v > 0;
        row.querySelector('[data-amount]').textContent = v ? money(v) : '-';
      });
      receiptTotal();
      $('#exampleModal').modal('show');
    }
    function closeModal(){
      $('#exampleModal').modal('hide');
    }
    function receiptTotal() {
      var t = 0;
      document.querySelectorAll('input[name="selected_field[]"]:checked').forEach(function (c) { t += parseFloat(current[c.value]) || 0; });
      document.getElementById('rc-total').textContent = money(t);
    }
    document.addEventListener('change', function (e) { if (e.target.name === 'selected_field[]') receiptTotal(); });

    function toggle(source) {
      document.getElementsByName('selected_field[]').forEach(function (c) { c.checked = source.checked; });
      receiptTotal();
    }

    function openPDF(){
      var array = [];
      document.querySelectorAll('input[name="selected_field[]"]:checked').forEach(function (c) { array.push(c.value); });
      if (!array.length) { alert(@json(__('Tick at least one item.'))); return; }
      var postData = {};
      postData.selected_field = array;
      postData.account_id = document.getElementById("account_id").value;
      postData.extra_desc = document.getElementById("extra_desc").value;
      postData.extra_desc_2 = document.getElementById("extra_desc_2").value;
      postData._token = "{{ csrf_token() }}";
      $.ajax({
        url: "{{ route('receipt.pdfDetails') }}",
        method: "POST",
        data: postData,
        success: function(response){
          pdf_generate(response);
          closeModal();
          setTimeout(function () { location.reload(); }, 800); // show the new receipt no. and print count
        }
      });
    }

    var height = 20;
    function pdf_generate(data){
      console.log(data);
      height = 20;
      var doc = new jsPDF("p", "mm", "a4");
      doc.setFontSize("15");
      doc.setFontType("bold");
      doc.text(105, height, data.header.name, null, null, 'center');
      doc.setFontSize("10");
      doc.setFontType("normal");
      data.header.lines.forEach(function (line) {
        doc.text(105, height+=4, line, null, null, 'center');
      });
      doc.setFontSize("18");
      doc.setFontType("bold");
      doc.text(105, height+=18, "OFFICIAL RECEIPT", null, null, 'center');
      doc.setFontSize("12");
      doc.text(20, height+=13, "Receipt No", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.receipt_no, null, null, '');
      doc.setFontType("bold");
      doc.text(20, height+=8, "Receipt Date", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.date_print, null, null, '');
      doc.setFontType("bold");
      doc.text(20, height+=8, "Received From", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.student_name, null, null, '');
      doc.setFontType("bold");
      doc.text(20, height+=8, "For", null, null, '');
      doc.setFontType("normal");
      doc.text(80, height, ":    "+data.for, null, null, '');
      
      doc.setDrawColor(0);
      doc.setFontSize("10");
      doc.setFontType("bold");
      doc.line(20, height+=10, 191, height);
      doc.text(21, height+=7, 'No.');
      doc.text(41, height, 'Item');
      doc.text(190, height, 'Amount (RM)', null, null, 'right');
      doc.line(20, height+=6, 191, height);
      var index = 1;
		  data.item.forEach(function (row) {
        doc.setFontType("normal");
        doc.text(21, height+=8, index.toFixed()+'.');
        doc.text(41, height, row.item_name);
        doc.text(190, height, row.cost.toFixed(2), null, null, 'right');
        index++;
      });
      index-=1;
      //footer
      height = 225;
      doc.setFontSize("10");
      doc.setFontType("bold");
      doc.text(21, height, data.total_english);
      doc.line(20, height+=2, 191, height);
      doc.line(20, height+=1, 191, height);
      doc.setFontSize("12");
      doc.text(21, height+=6, 'Item Total :  ' + index.toFixed());
      doc.text(155, height, "Subtotal :", null, null, 'right');
      doc.text(190, height, "RM "+ data.total.toFixed(2), null, null, 'right');
      doc.line(135, height+=2, 191, height);
      doc.line(135, height+=1, 191, height);
      doc.setFontSize("10");
      doc.text(21, 280, "This is computer generated receipt no signature required.");
      
      // var string = doc.output('datauristring');
      // var iframe = "<iframe width='100%' id='iframe11' height='100%' src='" + string + "'></iframe>"
      // var x = window.open();
      // x.document.open();
      // x.document.write(iframe);
      // x.document.close(); 
      doc.save(data.student_name+'('+data.for+').pdf');
      //location.reload();
    }
  </script>
@endpush
