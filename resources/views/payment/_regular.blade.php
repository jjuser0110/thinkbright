{{-- This month's regular expenses: what is recorded, skipped or still missing. --}}
@php
  $accounts = \App\Models\BankAccount::with('bank')->orderBy('account_name')->get();
  $done = $regular->filter(fn ($r) => $r->recorded || $r->isSkipped($ym))->count();
@endphp
<div class="card mb-3">
  <div class="card-header pb-0 d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
      <h6 class="mb-0">{{ __('Monthly bills') }}
        @if ($regular->isNotEmpty())<span class="badge {{ $done === $regular->count() ? 'bg-gradient-success' : 'bg-gradient-warning' }} ms-1">{{ __(':done of :total done', ['done' => $done, 'total' => $regular->count()]) }}</span>@endif
      </h6>
      <p class="text-xs text-secondary mb-0">{{ __('Bills you pay every month, like rent, internet or driver pay. Set them up once; each month they wait here. Check the amount and press Paid: it is then added to the expenses below. Skip if not paid this month.') }}</p>
    </div>
    <a href="{{ route('recurring_expense.index') }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-gear me-1"></i>{{ __('Manage monthly bills') }}</a>
  </div>
  <div class="card-body pt-2">
    @if ($regular->isEmpty())
      <div class="text-center py-2">
        <p class="text-sm text-secondary mb-2">{{ __('No monthly bills yet. Add rent, internet, electricity or driver pay once, and you never have to type them again.') }}</p>
        <a href="{{ route('recurring_expense.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add your first monthly bill') }}</a>
      </div>
    @else
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <tbody>
            @foreach ($regular as $r)
              <tr>
                <td style="width:1.5rem">
                  @if ($r->recorded)<i class="fa-solid fa-circle-check text-success"></i>
                  @elseif ($r->isSkipped($ym))<i class="fa-solid fa-forward text-secondary"></i>
                  @else<i class="fa-regular fa-circle text-warning"></i>@endif
                </td>
                <td>@allbranches<span class="text-xs text-secondary">{{ $r->branch?->name }} · </span>@endallbranches<strong>{{ $r->title }}</strong> <span class="text-xs text-secondary">{{ $r->categoryLabel() }}</span></td>
                @if ($r->recorded)
                  <td class="text-end">RM {{ number_format((float) $r->recorded->amount, 2) }}</td>
                  <td class="text-sm text-success" colspan="2">{{ __('Recorded') }}</td>
                @elseif ($r->isSkipped($ym))
                  <td class="text-end text-secondary">-</td>
                  <td class="text-sm text-secondary">{{ __('Skipped this month') }}</td>
                  <td><form method="POST" action="{{ route('recurring_expense.unskip', $r) }}">@csrf<input type="hidden" name="month" value="{{ $ym }}"><button class="btn btn-link btn-sm p-0 m-0">{{ __('Undo') }}</button></form></td>
                @else
                  <td colspan="3">
                    <form method="POST" action="{{ route('recurring_expense.pay', $r) }}" class="d-flex flex-wrap gap-2 align-items-center justify-content-end">
                      @csrf<input type="hidden" name="month" value="{{ $ym }}">
                      <input type="number" step="0.01" min="0.01" name="amount" required class="form-control form-control-sm" style="width:7rem" value="{{ $r->amount }}" placeholder="{{ $r->amount_varies ? __('Bill amount') : '' }}" aria-label="{{ __('Amount') }} · {{ $r->title }}" @if ($r->amount_varies) autofocus @endif>
                      <input type="date" name="paid_date" required class="form-control form-control-sm" style="width:9rem" value="{{ $r->dateIn($ym) }}" aria-label="{{ __('Date') }}">
                      <select name="bank_account_id" class="form-select form-select-sm" style="width:11rem" aria-label="{{ __('Paid from') }}">
                        <option value="">{{ __('Cash') }}</option>
                        @foreach ($accounts->where('branch_id', $r->branch_id) as $acc)<option value="{{ $acc->id }}" @selected($acc->id == $r->bank_account_id)>{{ $acc->bank?->name }} {{ $acc->account_name }}</option>@endforeach
                      </select>
                      <button class="btn btn-sm bg-gradient-success mb-0">{{ __('Paid') }}</button>
                      <button class="btn btn-sm btn-outline-secondary mb-0" formaction="{{ route('recurring_expense.skip', $r) }}" formnovalidate>{{ __('Skip') }}</button>
                    </form>
                  </td>
                @endif
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>
</div>
