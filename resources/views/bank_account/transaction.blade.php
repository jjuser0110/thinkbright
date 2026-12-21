@extends('layouts.app')

@section('title', __('Transactions'))

@section('body')
<x-page-header :title="($bankAccount->bank->name ?? '').' - '.$bankAccount->account_name" :subtitle="$bankAccount->account_no">
  <button type="button" class="btn btn-sm btn-outline-success mb-0" onclick="openTransactionModal('deposit', {{ $bankAccount->id }}, @js($bankAccount->bank->name ?? ''), @js($bankAccount->account_name ?? ''), @js($bankAccount->account_no ?? ''))"><i class="fa-solid fa-arrow-down me-1"></i>{{ __('Deposit') }}</button>
  <button type="button" class="btn btn-sm btn-outline-danger mb-0" onclick="openTransactionModal('withdraw', {{ $bankAccount->id }}, @js($bankAccount->bank->name ?? ''), @js($bankAccount->account_name ?? ''), @js($bankAccount->account_no ?? ''))"><i class="fa-solid fa-arrow-up me-1"></i>{{ __('Withdraw') }}</button>
</x-page-header>
<x-filter-row table="#example1" />
<div>
  <div class="card">
    <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Transactions') }}</h6></div>
      <div class="card-body p-3">

        <div class="table-responsive">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  <th>{{ __('Date') }}</th>
                  <th>{{ __('Description') }}</th>
                  <th class="text-end">{{ __('Amount') }} (RM)</th>
                  <th class="no-sort text-end">{{ __('Action') }}</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($bankAccount->transactions as $transaction)
                  <tr>
                    <td>{{ $transaction->date }}</td>
                    <td>{{ $transaction->shownDescription() }}<br>
                        @unless ($transaction->hidesPerson())<span class="text-small"><i>{{ $transaction->remarks }}</i></span>@endunless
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
                    <td class="text-end">
                      @if ($transaction->source_type)
                        <span class="text-xs text-secondary" title="{{ __('Change it from the linked record.') }}">{{ __('Linked') }}</span>
                      @else
                        <x-actions>
                        <a href="javascript:void(0)" onclick="openTransactionModal('{{ $transaction->type }}', {{ $bankAccount->id }}, @js($bankAccount->bank->name ?? ''), @js($bankAccount->account_name ?? ''), @js($bankAccount->account_no ?? ''), {{ $transaction->id }}, {{ $transaction->amount }}, '{{ $transaction->date }}', @js($transaction->remarks))" title="{{ __('Edit') }}" role="button">
                            <i class="fas fa-pencil-alt"></i>
                        </a>
                        @if(Auth::user()->role == "superadmin")
                            <form method="post" action="{{ route('bank_account.transaction.destroy', $transaction) }}" class="d-inline" data-confirm="{{ __('Are you sure you want to delete?') }}">@csrf<button type="submit" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>
                        @endif
                        </x-actions>
                      @endif
                    </td>
                  </tr>
                  @endforeach
              </tbody>
              <tfoot>
                <td colspan="2"></td>
                <td style="text-align: right;"><strong>{{ $bankAccount->amount }}</strong></td>
                <td>
                    <form method="post" action="{{ route('bank_account.recalculate', $bankAccount) }}" class="d-inline">@csrf<button type="submit" class="btn btn-link p-0 m-0 text-reset" style="text-decoration: none;" title="{{ __('Recalculate') }}">
                        <i class="fas fa-refresh"></i>
                    </button></form>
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
        let buttonLabel = type === 'deposit' ? @json(__('Deposit')) : @json(__('Withdraw'));

        if (transactionId !== null) {
            $('#transactionId').val(transactionId);
            actionUrl = "{{ route('bank_account.transaction.update') }}";
            buttonLabel = @json(__('Update'));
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
