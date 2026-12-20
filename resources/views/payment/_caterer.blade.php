{{-- The lunch caterer: what is unpaid (any month) with the Pay form, and the payments made (with Undo). --}}
<div class="card mb-3" id="caterer">
  <div class="card-header pb-0">
    <h6 class="tb-card-title">{{ __('Lunch caterer') }}</h6>
    <p class="tb-help mb-0">{{ __('Each day\'s lunch is already counted as an expense. Choose the last day you are paying for: all unpaid lunches up to that day are paid together.') }}</p>
  </div>
  <div class="card-body pt-2">
    @forelse ($caterer as $c)
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
        <div>
          @allbranches<span class="text-xs text-secondary">{{ $c['branch']?->name }} · </span>@endallbranches
          <span class="text-sm">{{ __('Unpaid since :date', ['date' => $c['since']->format('j M Y')]) }}:</span>
          <strong class="text-warning">RM {{ $rm($c['amount']) }}</strong>
          <span class="text-sm text-secondary">({{ trans_choice(':count day|:count days', $c['days']) }})</span>
        </div>
        <form method="POST" action="{{ route('lunch.caterer.pay') }}" class="d-flex flex-wrap gap-2 align-items-end" data-caterer-pay="{{ json_encode($c['byDay']) }}">@csrf
          <input type="hidden" name="branch_id" value="{{ $c['branch_id'] }}">
          <label class="text-xs mb-0">{{ __('Pay up to') }}
            <input type="date" name="up_to" required class="form-control form-control-sm" style="width:9rem" min="{{ $c['since']->toDateString() }}" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}"></label>
          <label class="text-xs mb-0">{{ __('Paid on') }}
            <input type="date" name="paid_on" required class="form-control form-control-sm" style="width:9rem" value="{{ now()->toDateString() }}"></label>
          <label class="text-xs mb-0">{{ __('Paid from') }}
            <select name="bank_account_id" class="form-select form-select-sm" style="width:11rem">
              <option value="">{{ __('Cash') }}</option>
              @foreach ($c['accounts'] as $acc)<option value="{{ $acc->id }}">{{ $acc->bank?->name }} {{ $acc->account_name }}</option>@endforeach
            </select></label>
          <label class="text-xs mb-0">{{ __('Note') }}
            <input type="text" name="note" maxlength="255" class="form-control form-control-sm" style="width:9rem"></label>
          <button class="btn btn-sm bg-gradient-success mb-0">{{ __('Pay caterer') }} · RM <span data-caterer-total>{{ $rm($c['amount']) }}</span></button>
        </form>
      </div>
    @empty
      <p class="text-sm text-success mb-0 py-2"><i class="fa-solid fa-circle-check me-1"></i>{{ __('All lunches are paid.') }}</p>
    @endforelse

    @if ($settlements->isNotEmpty())
      <div class="tb-overline mt-3 mb-1">{{ __('Caterer payments') }} {{ $date->format('m/Y') }}</div>
      @foreach ($settlements as $s)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-1 text-sm">
          <div>
            @allbranches<span class="text-xs text-secondary">{{ $s->branch?->name }} · </span>@endallbranches
            {{ $s->range }} · <strong>RM {{ $rm($s->amount) }}</strong> · {{ __('Paid on') }} {{ $s->paid_on->format('d M Y') }} ({{ $s->paidFrom() }})@if ($s->note) · {{ $s->note }}@endif
          </div>
          <form method="POST" action="{{ route('lunch.caterer.destroy', $s) }}" data-confirm="{{ __('Undo this caterer payment? Its bank payment is removed and its lunches are unpaid again.') }}">@csrf
            <button class="btn btn-sm btn-outline-danger mb-0 py-1">{{ __('Undo') }}</button>
          </form>
        </div>
      @endforeach
    @endif
  </div>
</div>
<script>
  // The button shows what will be paid: the unpaid lunches up to the chosen day.
  document.querySelectorAll('[data-caterer-pay]').forEach(function (form) {
    var days = JSON.parse(form.getAttribute('data-caterer-pay'));
    function show() {
      var sum = 0;
      Object.keys(days).forEach(function (d) { if (d <= form.elements.up_to.value) sum += days[d]; });
      form.querySelector('[data-caterer-total]').textContent = sum.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    form.elements.up_to.addEventListener('input', show);
    show();
  });
</script>
