<div class="modal fade" id="transactionModal" tabindex="-1" aria-labelledby="transactionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title tb-card-title" id="transactionModalLabel">{{ __('Transaction') }}</h5>
                <button type="button" class="btn-close" onclick="$('#transactionModal').modal('hide');" aria-label="{{ __('Close') }}">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="transactionForm" method="POST">
                @csrf
                <div class="modal-body">
                    <input type="hidden" name="bank_account_id" id="bankAccountId">
                    <input type="hidden" name="transaction_id" id="transactionId">
                    <div class="form-group">
                        <label class="form-label" for="bankName">{{ __('Bank Name') }}</label>
                        <input type="text" class="form-control" id="bankName" readonly>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="accountName">{{ __('Account Name') }}</label>
                        <input type="text" class="form-control" id="accountName" readonly>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="accountNo">{{ __('Account Number') }}</label>
                        <input type="text" class="form-control" id="accountNo" readonly>
                    </div>

                    <div class="form-group">
                        <label class="form-label tb-required" for="amount">{{ __('Amount') }} (RM)</label>
                        <input type="number" step="0.01" min="0.01" class="form-control" name="amount" id="amount" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label tb-required" for="date">{{ __('Date') }}</label>
                        <input type="date" class="form-control" name="date" id="date" value="{{ date('Y-m-d') }}" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="remarks">{{ __('Remarks') }}</label>
                        <textarea class="form-control" name="remarks" id="remarks"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary mb-0" onclick="$('#transactionModal').modal('hide');">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn bg-gradient-primary mb-0" id="transactionSubmitBtn">{{ __('Submit') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
