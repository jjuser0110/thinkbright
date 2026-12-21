@extends('layouts.app')

@section('title', __('Bank Accounts'))

@section('body')
<x-page-header :subtitle="__('Each account\'s balance, from its money in and out.')" :title="__('Bank Accounts')">
  <a href="{{ route('bank_account.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Bank Account') }}</a>
</x-page-header>
<x-filter-row table="#example1" />
<div>
  <div class="card">
      <div class="card-body p-3">

        <div class="table-responsive">
            <table id="example1" class="table table-striped align-middle tb-list">
              <thead>
                <tr>
                  @allbranches<th>{{ __('Branch') }}</th>@endallbranches<th>{{ __('Bank Name') }}</th>
                  <th>{{ __('Account Name') }}</th>
                  <th>{{ __('Account No') }}</th>
                  <th class="text-end">{{ __('Amount') }}</th>
                  <th class="no-sort">{{ __('Money in / out') }}</th>
                  <th class="no-sort text-end">{{ __('Action') }}</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($bankAccounts as $bankAccount)
                  <tr>
                    @allbranches<td>{{ $bankAccount->branch?->name }}</td>@endallbranches
                    <td>{{ $bankAccount->bank->name ?? "" }}</td>
                    <td>{{ $bankAccount->account_name ?? "" }}</td>
                    <td>{{ $bankAccount->account_no ?? "" }}</td>
                    <td class="text-end">{{ $bankAccount->amount ?? "" }}</td>
                    <td class="text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-success mb-0" onclick="openTransactionModal('deposit', {{ $bankAccount->id }}, @js($bankAccount->bank->name ?? ''), @js($bankAccount->account_name ?? ''), @js($bankAccount->account_no ?? ''))"><i class="fa-solid fa-arrow-down me-1"></i>{{ __('Deposit') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-danger mb-0" onclick="openTransactionModal('withdraw', {{ $bankAccount->id }}, @js($bankAccount->bank->name ?? ''), @js($bankAccount->account_name ?? ''), @js($bankAccount->account_no ?? ''))"><i class="fa-solid fa-arrow-up me-1"></i>{{ __('Withdraw') }}</button>
                        <a class="btn btn-sm btn-outline-secondary mb-0" href="{{ route('bank_account.transaction', $bankAccount) }}"><i class="fa-solid fa-list me-1"></i>{{ __('View Log') }}</a>
                    </td>
                    <td class="text-end">
                      <x-actions>
                        <a href="{{ route('bank_account.edit', $bankAccount) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
                        @if(Auth::user()->role == "superadmin")
                          <form method="post" action="{{ route('bank_account.destroy', $bankAccount) }}" class="d-inline" data-confirm="{{ __('Are you sure you want to delete?') }}">@csrf<button type="submit" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>
                        @endif
                      </x-actions>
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

        let buttonLabel = type === 'deposit' ? @json(__('Deposit')) : @json(__('Withdraw'));
        $('#transactionSubmitBtn').text(buttonLabel);

        $('#transactionModalLabel').text(buttonLabel);
        $('#transactionModal').modal('show');
    }
</script>
@endsection
