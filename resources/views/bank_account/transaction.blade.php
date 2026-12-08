@extends('layouts.app')

@section('body')
<div>
  <div class="card">
    <div class="card-header pb-0"><h6 class="mb-0">{{ $bankAccount->bank->name ?? '' }} - {{ $bankAccount->account_name }} ({{ $bankAccount->account_no }})</h6></div>
      <div class="card-body p-3">
        <button class="btn btn-sm btn-success" onclick="openTransactionModal('deposit', {{ $bankAccount->id }}, '{{ $bankAccount->bank->name ?? '' }}', '{{ $bankAccount->account_name ?? '' }}', '{{ $bankAccount->account_no ?? '' }}')">
            Deposit
        </button>
        <button class="btn btn-sm btn-danger" onclick="openTransactionModal('withdraw', {{ $bankAccount->id }}, '{{ $bankAccount->bank->name ?? '' }}', '{{ $bankAccount->account_name ?? '' }}', '{{ $bankAccount->account_no ?? '' }}')">
            Withdraw
        </button>

        <div class="row">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Description</th>
                  <th>Amount (RM)</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                @foreach ($bankAccount->transactions as $transaction)
                  <tr>
                    <td>{{ $transaction->date }}</td>
                    <td>{{ $transaction->description }}<br>
                        <span class="text-small"><i>{{ $transaction->remarks }}</i></span>
                        @if ($link = $transaction->sourceLink())
                          <br><a href="{{ $link[1] }}" class="text-xs"><i class="fa-solid fa-link me-1"></i>{{ $link[0] }}</a>
                        @endif

                    </td>
                    <td style="text-align: right;">
                        @if (in_array($transaction->type, ['capital', 'deposit']))
                            <span class="text-success">{{ $transaction->amount }}</span>
                        @else
                            <span class="text-danger">{{ $transaction->amount }}</span>
                        @endif
                    </td>
                    <td>
                      @if ($transaction->source_type)
                        <span class="text-xs text-secondary" title="{{ __('Change it from the linked record.') }}">{{ __('Linked') }}</span>
                      @else
                        <a style="text-decoration: none; color: inherit;" onclick="openTransactionModal('{{ $transaction->type }}', {{ $bankAccount->id }}, '{{ $bankAccount->bank->name ?? '' }}', '{{ $bankAccount->account_name ?? '' }}', '{{ $bankAccount->account_no ?? '' }}', {{ $transaction->id }}, {{ $transaction->amount }}, '{{ $transaction->date }}', '{{ $transaction->remarks }}')" title="Edit">
                            <i class="fas fa-pencil-alt"></i>
                        </a>
                        &nbsp;&nbsp;
                        @if(Auth::user()->role == "superadmin")
                            <button type="button" style="background: none; padding: 0px; border: none; color: inherit;" onclick="if(confirm('Are you sure you want to delete?')){ window.location.href='{{ route('bank_account.transaction.destroy', $transaction) }}' }"><i class="fas fa-trash-alt"></i></button>
                        @endif
                      @endif
                    </td>
                  </tr>
                  @endforeach
              </tbody>
              <tfoot>
                <td colspan="2"></td>
                <td style="text-align: right;"><strong>{{ $bankAccount->amount }}</strong></td>
                <td>
                    <a style="text-decoration: none; color: inherit;" href="{{ route('bank_account.recalculate', $bankAccount) }}" title="Recalculate">
                        <i class="fas fa-refresh"></i>
                    </a>
                </td>
              </tfoot>
            </table>
        </div>
      </div>
    </div>
</div>

@include('bank_account.transaction_modal')
@include('layouts.partials.datatables', ['table' => '#example1', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]]]])
@endsection


@section('scripts')
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<script>
    $(function () {
      
    });
</script>
<script>
    function openTransactionModal(type, bankAccountId, bankName, accountName, accountNo, transactionId = null, amount = null, date = null, remarks = null) {
        $('#bankAccountId').val(bankAccountId);
        $('#bankName').val(bankName);
        $('#accountName').val(accountName);
        $('#accountNo').val(accountNo);
        let actionUrl = type === 'deposit' ? "{{ route('bank_account.transaction.deposit') }}" : "{{ route('bank_account.transaction.withdraw') }}";
        let buttonLabel = type === 'deposit' ? 'Deposit' : 'Withdraw';

        if (transactionId !== null) {
            $('#transactionId').val(transactionId);
            actionUrl = "{{ route('bank_account.transaction.update') }}";
            buttonLabel = 'Update';
        }
        if (amount !== null) {
            let positiveAmount = Math.abs(amount);
            $('#amount').val(positiveAmount);
        }
        if (date !== null) {
            $('#date').val(date);
        }
        if (remarks !== null) {
            $('#remarks').val(remarks);
        }

        $('#transactionForm').attr('action', actionUrl);
        $('#transactionSubmitBtn').text(buttonLabel);

        $('#transactionModalLabel').text(buttonLabel);
        $('#transactionModal').modal('show');
    }
</script>
@endsection
