@extends('layouts.app')

@section('body')
<div>
  <div class="card">
    <div class="card-header pb-0 d-flex justify-content-between align-items-center">
      <h6 class="mb-0">{{ __('Bank Accounts') }}</h6>
      <a href="{{ route('bank_account.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Bank Account') }}</a>
    </div>
      <div class="card-body p-3">

        <div class="row">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  @allbranches<th>{{ __('Branch') }}</th>@endallbranches<th>Bank Name</th>
                  <th>Account Name</th>
                  <th>Account No</th>
                  <th>Amount</th>
                  <th></th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                @foreach ($bankAccounts as $bankAccount)
                  <tr>
                    @allbranches<td>{{ $bankAccount->branch?->name }}</td>@endallbranches
                    <td>{{ $bankAccount->bank->name ?? "" }}</td>
                    <td>{{ $bankAccount->account_name ?? "" }}</td>
                    <td>{{ $bankAccount->account_no ?? "" }}</td>
                    <td>{{ $bankAccount->amount ?? "" }}</td>
                    <td>
                        <button class="btn btn-sm btn-success" onclick="openTransactionModal('deposit', {{ $bankAccount->id }}, '{{ $bankAccount->bank->name ?? '' }}', '{{ $bankAccount->account_name ?? '' }}', '{{ $bankAccount->account_no ?? '' }}')">
                            Deposit
                        </button>
                        <button class="btn btn-sm btn-danger" onclick="openTransactionModal('withdraw', {{ $bankAccount->id }}, '{{ $bankAccount->bank->name ?? '' }}', '{{ $bankAccount->account_name ?? '' }}', '{{ $bankAccount->account_no ?? '' }}')">
                            Withdraw
                        </button>
                        <button class="btn btn-sm btn-primary" onclick="window.location.href='{{ route('bank_account.transaction', $bankAccount) }}'">View Log</button>
                    </td>
                    <td>
                      <a style="text-decoration: none; color: inherit;" href="{{ route('bank_account.edit', $bankAccount) }}" title="Edit">
                        <i class="fas fa-pencil-alt"></i>
                      </a>
                      &nbsp;&nbsp;
                      @if(Auth::user()->role == "superadmin")
                        <button type="button" style="background: none; padding: 0px; border: none; color: inherit;" onclick="if(confirm('Are you sure you want to delete?')){ window.location.href='{{ route('bank_account.destroy', $bankAccount) }}' }"><i class="fas fa-trash-alt"></i></button>
                      @endif
                    </td>
                  </tr>
                  @endforeach
              </tbody>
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
<script src="{{ asset('plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script>
    $(function () {
      
    });
</script>
<script>
    function openTransactionModal(type, bankAccountId, bankName, accountName, accountNo) {
        $('#bankAccountId').val(bankAccountId);
        $('#bankName').val(bankName);
        $('#accountName').val(accountName);
        $('#accountNo').val(accountNo);

        let actionUrl = type === 'deposit' ? "{{ route('bank_account.transaction.deposit') }}" : "{{ route('bank_account.transaction.withdraw') }}";
        $('#transactionForm').attr('action', actionUrl);

        let buttonLabel = type === 'deposit' ? 'Deposit' : 'Withdraw';
        $('#transactionSubmitBtn').text(buttonLabel);

        $('#transactionModalLabel').text(buttonLabel);
        $('#transactionModal').modal('show');
    }
</script>
@endsection
