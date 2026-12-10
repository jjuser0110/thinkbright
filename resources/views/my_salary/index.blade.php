@extends('layouts.app')

@section('title', __('My Payslips'))

@section('body')
<div class="card">
  <div class="card-header pb-0">
    <h6 class="mb-0">{{ __('My Payslips') }}</h6>
    <p class="text-sm text-secondary mb-0">{{ __('Your payslips. Press the PDF button to download one.') }}</p>
  </div>
  <div class="card-body">
    @if ($salaries->isEmpty())
      <p class="text-sm text-secondary mb-0">{{ __('No payslip yet.') }}</p>
    @else
    <div class="table-responsive">
      <table id="my-salary-table" class="table table-striped align-middle tb-list mb-0">
        <thead>
          <tr>
            <th>{{ __('Month') }}</th>
            <th>{{ __('Payment date') }}</th>
            <th class="text-end">{{ __('Gross pay (RM)') }}</th>
            <th class="text-end">{{ __('Deduction (RM)') }}</th>
            <th class="text-end">{{ __('Addition (RM)') }}</th>
            <th class="text-end">{{ __('Net pay (RM)') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($salaries as $s)
            <tr>
              <td class="text-sm font-weight-bold">{{ $s->year_month ? \Carbon\Carbon::parse($s->year_month.'-01')->format('F Y') : '-' }}</td>
              <td class="text-sm">{{ $s->payment_date ? \Carbon\Carbon::parse($s->payment_date)->format('d M Y') : '-' }}</td>
              <td class="text-sm text-end">{{ number_format((float) $s->gross_pay, 2) }}</td>
              <td class="text-sm text-end">{{ number_format((float) $s->total_deduction, 2) }}</td>
              <td class="text-sm text-end">{{ number_format((float) $s->total_additions, 2) }}</td>
              <td class="text-sm text-end font-weight-bold">{{ number_format((float) $s->net_pay, 2) }}</td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-primary mb-0" onclick="openPDF({{ $s->id }})"><i class="fa-solid fa-file-pdf me-1"></i>PDF</button>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @endif
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#my-salary-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]]]])
@endsection

@push('scripts')
<script>
    function openPDF(id){
      $.ajax({
        url: "{{ route('my_salary.pdf') }}",
        method: "POST",
        data: { salary_id: id, _token: "{{ csrf_token() }}" },
        success: function(response){ pdf_generate(response); }
      });
    }

    var height = 20;
    function pdf_generate(data){
      var total_gross = 0;
      var total_deduction = 0;
      var total_pay = 0;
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
      doc.text(20, height+=18, "Pay Slip", null, null);
      doc.setFontSize("12");
      doc.text(190, height, "Pay Day", null, null,'right');
      doc.setFontType("normal");
      doc.text(190, height+=5, data.payment_date, null, null,'right');
      doc.text(20, height+=5, data.user.name, null, null);
      doc.text(20, height+=5, data.user.ic, null, null);
      
      doc.setFontType("bold");
      doc.text(190, height-=3, "Pay Month", null, null,'right');
      doc.setFontType("normal");
      doc.text(190, height+=5, data.year_month, null, null,'right');

      right_hand_height = height + 20;
      left_hand_height = height+20;

      doc.setFontSize("14");
      doc.setFontType("bold");
      doc.text(20, right_hand_height, "Earnings", null, null, '');
      doc.text(150, right_hand_height, "Amount MYR", null, null, 'right');
      doc.setDrawColor(0);
      doc.line(20, right_hand_height+=2, 150, right_hand_height);
      doc.setFontSize("11");
      doc.setFontType("normal");
      if(data.basic>0){
        doc.text(20, right_hand_height+=5, "Basic", null, null, '');
        doc.text(150, right_hand_height, data.basic.toFixed(2), null, null, 'right');
      }
      if(data.overtime>0){
        doc.text(20, right_hand_height+=5, "OT", null, null, '');
        doc.text(150, right_hand_height, data.overtime.toFixed(2), null, null, 'right');
      }
      if(Number(data.commission)>0){
        doc.text(20, right_hand_height+=5, "Teaching commission", null, null, '');
        doc.text(150, right_hand_height, Number(data.commission).toFixed(2), null, null, 'right');
      }
      if(Number(data.handling_commission)>0){
        doc.text(20, right_hand_height+=5, "Handling commission", null, null, '');
        doc.text(150, right_hand_height, Number(data.handling_commission).toFixed(2), null, null, 'right');
      }
      if(data.allowances>0){
        doc.text(20, right_hand_height+=5, "Allowances", null, null, '');
        doc.text(150, right_hand_height, data.allowances.toFixed(2), null, null, 'right');
      }
      if(data.reimbursement>0){
        doc.text(20, right_hand_height+=5, "Reimbursement", null, null, '');
        doc.text(150, right_hand_height, data.reimbursement.toFixed(2), null, null, 'right');
      }
      if(data.extra>0){
        doc.text(20, right_hand_height+=5, "Extra", null, null, '');
        doc.text(150, right_hand_height, data.extra.toFixed(2), null, null, 'right');
      }

      doc.setDrawColor(0);
      doc.line(20, right_hand_height+=2, 150, right_hand_height);
      
      doc.setFontType("bold");
      if(data.gross_pay>0 || data.total_additions>0){
        total_gross = data.gross_pay+ +data.total_additions;
        doc.text(20, right_hand_height+=5, "Total Earnings", null, null, '');
        doc.text(150, right_hand_height, total_gross.toFixed(2), null, null, 'right');
      }

      
      doc.setFontSize("14");
      doc.setFontType("bold");
      doc.text(20, right_hand_height+=20, "Deductions", null, null, '');
      doc.text(150, right_hand_height, "Amount MYR", null, null, 'right');
      doc.setDrawColor(0);
      doc.line(20, right_hand_height+=2, 150, right_hand_height);
      doc.setFontSize("11");
      doc.setFontType("normal");
      if(data.epf>0){
        doc.text(20, right_hand_height+=5, "EPF", null, null, '');
        doc.text(150, right_hand_height, data.epf.toFixed(2), null, null, 'right');
      }
      if(data.socso>0){
        doc.text(20, right_hand_height+=5, "Socso", null, null, '');
        doc.text(150, right_hand_height, data.socso.toFixed(2), null, null, 'right');
      }
      if(data.advance>0){
        doc.text(20, right_hand_height+=5, "Advance", null, null, '');
        doc.text(150, right_hand_height, data.advance.toFixed(2), null, null, 'right');
      }
      if(data.income_tax>0){
        doc.text(20, right_hand_height+=5, "PCB", null, null, '');
        doc.text(150, right_hand_height, data.income_tax.toFixed(2), null, null, 'right');
      }
      if(data.employee_s_p>0){
        doc.text(20, right_hand_height+=5, "SIP Contribution", null, null, '');
        doc.text(150, right_hand_height, data.employee_s_p.toFixed(2), null, null, 'right');
      }
      doc.setFontType("bold");
      doc.setDrawColor(0);
      doc.line(20, right_hand_height+=2, 150, right_hand_height);
      if(data.total_deduction>0){
        total_deduction = data.total_deduction;
        doc.text(20, right_hand_height+=5, "Total Deductions", null, null, '');
        doc.text(150, right_hand_height, data.total_deduction.toFixed(2), null, null, 'right');
      }

      doc.setFontSize("14");
      doc.setFontType("normal");
      doc.setDrawColor(0);
      doc.line(20, right_hand_height+=15, 150, right_hand_height);
      doc.text(20, right_hand_height+=8, "TAKE HOME PAY", null, null, '');
      doc.text(150, right_hand_height, data.net_pay.toFixed(2), null, null, 'right');
      doc.setDrawColor(0);
      doc.line(20, right_hand_height+=5, 150, right_hand_height);
      doc.setFontSize("11");


      
      if(data.employer_epf>0){
        doc.text(20, right_hand_height+=15, "Employers Provident Fund", null, null, '');
        doc.text(150, right_hand_height, data.employer_epf.toFixed(2), null, null, 'right');
        doc.setDrawColor(0.5);
        doc.line(20, right_hand_height+=2, 150, right_hand_height);
      }
      if(data.employer_socso>0){
        doc.text(20, right_hand_height+=6, "Socso (Employer)", null, null, '');
        doc.text(150, right_hand_height, data.employer_socso.toFixed(2), null, null, 'right');
        doc.setDrawColor(0.5);
        doc.line(20, right_hand_height+=2, 150, right_hand_height);
      }
      if(data.employer_s_p>0){
        doc.text(20, right_hand_height+=6, "SIP Employer's Contribution", null, null, '');
        doc.text(150, right_hand_height, data.employer_s_p.toFixed(2), null, null, 'right');
        doc.setDrawColor(0.5);
        doc.line(20, right_hand_height+=2, 150, right_hand_height);
      }
      // doc.setFontType("normal");
      // doc.text(80, height, ":    "+data.receipt_no, null, null, '');
      // doc.setFontType("bold");
      // doc.text(20, height+=8, "Receipt Date", null, null, '');
      // doc.setFontType("normal");
      // doc.text(80, height, ":    "+data.date_print, null, null, '');
      // doc.setFontType("bold");
      // doc.text(20, height+=8, "Received From", null, null, '');
      // doc.setFontType("normal");
      // doc.text(80, height, ":    "+data.student_name, null, null, '');
      // doc.setFontType("bold");
      // doc.text(20, height+=8, "For", null, null, '');
      // doc.setFontType("normal");
      // doc.text(80, height, ":    "+data.for, null, null, '');
      
      // doc.setDrawColor(0);
      // doc.setFontSize("10");
      // doc.setFontType("bold");
      // doc.line(20, height+=10, 191, height);
      // doc.text(21, height+=7, 'No.');
      // doc.text(41, height, 'Item');
      // doc.text(190, height, 'Amount (RM)', null, null, 'right');
      // doc.line(20, height+=6, 191, height);
      // var index = 1;
		  // data.item.forEach(function (row) {
      //   doc.setFontType("normal");
      //   doc.text(21, height+=8, index.toFixed()+'.');
      //   doc.text(41, height, row.item_name);
      //   doc.text(190, height, row.cost.toFixed(2), null, null, 'right');
      //   index++;
      // });
      // index-=1;
      //footer
      // height = 225;
      // doc.setFontSize("10");
      // doc.setFontType("bold");
      // doc.text(21, height, data.total_english);
      // doc.line(20, height+=2, 191, height);
      // doc.line(20, height+=1, 191, height);
      // doc.setFontSize("12");
      // doc.text(21, height+=6, 'Item Total :  ' + index.toFixed());
      // doc.text(155, height, "Subtotal :", null, null, 'right');
      // doc.text(190, height, "RM "+ data.total.toFixed(2), null, null, 'right');
      // doc.line(135, height+=2, 191, height);
      // doc.line(135, height+=1, 191, height);
      // doc.setFontSize("10");
      // doc.text(21, 280, "This is computer generated receipt no signature required.");
      
      // var string = doc.output('datauristring');
      // var iframe = "<iframe width='100%' id='iframe11' height='100%' src='" + string + "'></iframe>"
      // var x = window.open();
      // x.document.open();
      // x.document.write(iframe);
      // x.document.close(); 
      doc.save(data.user.name+'('+data.year_month+').pdf');
      //location.reload();
    }
</script>
@endpush
