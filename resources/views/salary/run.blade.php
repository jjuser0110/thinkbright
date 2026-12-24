@extends('layouts.app')

@section('title', __('Payroll').' · '.\Carbon\Carbon::createFromFormat('Y-m-d', $ym.'-01')->format('M Y'))
@section('crumb', __('Payroll').' '.substr($ym, 5, 2).'/'.substr($ym, 0, 4))

@section('body')
{{-- One month's salaries, like Monthly Account: every teacher is filled in; click an amount to change it; tick Paid when the money is sent. --}}
@php
  $money = fn ($v) => (float) $v ? number_format((float) $v, 2) : '-';
  $cols = [
    'basic' => __('Basic'), 'commission' => __('Teaching comm.'), 'handling_commission' => __('Handling comm.'),
    'allowances' => __('Allowance'), 'overtime' => __('OT'), 'extra' => __('Bonus'), 'advance' => __('Advance'),
    'epf' => __('EPF'), 'socso' => __('SOCSO'), 'employee_s_p' => __('EIS'), 'income_tax' => __('Tax'),
  ];
  $editable = ['allowances', 'overtime', 'extra', 'advance'];
  $bankName = fn ($id) => ($a = $accounts->firstWhere('id', $id)) ? trim(($a->bank?->name ?? '').' '.$a->account_name) : __('Cash');
  $unpaid = $salaries->reject->isPaid();
@endphp
@include('layouts.partials.sheet_css')
<x-page-header :subtitle="__('Every teacher\'s pay this month: pay them and print payslips.')" :title="__('Payroll').' '.substr($ym, 5, 2).'/'.substr($ym, 0, 4)">
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <form method="GET" action="{{ route('salary.run') }}">
      <input type="month" class="form-control form-control-sm" name="month" value="{{ $ym }}" max="{{ now()->format('Y-m') }}" onchange="this.form.submit()" aria-label="{{ __('Salary for month') }}">
    </form>
    @if ($unpaid->isNotEmpty())
      <button type="button" class="btn btn-sm bg-gradient-success mb-0" data-pay-all>{{ __('Pay all not paid (:count)', ['count' => $unpaid->count()]) }}</button>
    @endif
  </div>
</x-page-header>

<div class="tb-stats">
  @foreach ([
    [__('Teachers'), 'fa-users', '', $salaries->count()],
    [__('Total net pay'), 'fa-file-invoice', '', 'RM '.number_format($salaries->sum(fn ($s) => (float) $s->net_pay), 2)],
    [__('Paid'), 'fa-check', 'text-success', 'RM '.number_format($salaries->filter->isPaid()->sum(fn ($s) => (float) $s->net_pay), 2).' ('.$salaries->filter->isPaid()->count().')'],
    [__('Not paid yet'), 'fa-hourglass-half', 'text-danger', 'RM '.number_format($unpaid->sum(fn ($s) => (float) $s->net_pay), 2).' ('.$unpaid->count().')'],
  ] as [$label, $icon, $color, $value])
    <div class="tb-stat"><div class="tb-stat-head"><span class="tb-stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span><span class="tb-stat-label">{{ $label }}</span></div>
      <div class="tb-stat-value {{ $color }}">{{ $value }}</div>
    </div>
  @endforeach
</div>

<div class="card">
  <div class="card-body p-3">
    <div class="d-flex flex-wrap gap-2 mb-3">
      <input type="search" class="form-control form-control-sm" style="max-width:16rem" id="find" placeholder="{{ __('Find teacher...') }}" aria-label="{{ __('Find teacher') }}">
      <select class="form-select form-select-sm" style="max-width:12rem" id="show" aria-label="{{ __('Show') }}">
        <option value="all">{{ __('All teachers') }}</option>
        <option value="paid">{{ __('Paid') }}</option>
        <option value="unpaid">{{ __('Not paid yet') }}</option>
      </select>
      <span class="tb-help mt-0 align-self-center">{{ __('Basic, commission and EPF / SOCSO / EIS / tax are worked out for you. Click a name to see the teacher, or an amount to change it. Tick Paid when the money is sent.') }}</span>
    </div>
    <div class="tb-bill-wrap">
      <table class="table tb-bill mb-0" id="salary-sheet">
        <thead>
          <tr>
            <th class="tb-stick tb-num text-center">#</th>
            <th class="tb-stick tb-stick-2">{{ __('Teacher') }}</th>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            @foreach ($cols as $k => $label)<th class="text-end">{{ $label }}</th>@endforeach
            <th class="text-end">{{ __('Net pay') }}</th>
            <th class="text-center">{{ __('Paid') }}</th>
            <th class="text-center">{{ __('Payslip') }}</th>
            <th class="no-sort text-end">{{ __('Action') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($salaries as $i => $s)
            @php
              $auto = $s->isPaid() ? [] : \App\Support\Statutory::for($s);
              if (! $s->isPaid() && ($typed = \App\Support\SalaryCommission::typed($s->id))) $auto += array_intersect_key(\App\Support\SalaryCommission::auto($s), array_flip($typed));
              // Joined or left this month: basic by days.
              [$days, $of] = $s->user?->daysEmployed((int) $s->year, (int) $s->month) ?? [1, 1];
              if ($days < $of && ! $s->isPaid()) $auto['basic'] = $s->user->basicFor((int) $s->year, (int) $s->month);
              $left = $s->user && (! $s->user->is_active || $s->user->last_day?->lt(today()));
            @endphp
            <tr class="{{ $s->isPaid() ? 'tb-paid' : '' }}" data-name="{{ \Illuminate\Support\Str::lower($s->user?->name) }}" data-paid="{{ $s->isPaid() ? 1 : 0 }}">
              <td class="tb-stick tb-num text-center text-secondary">{{ $i + 1 }}</td>
              <td class="tb-stick tb-stick-2">@if ($s->user)<a href="{{ route('user.show', $s->user) }}" class="text-body font-weight-bold">{{ $s->user->name }}</a>@if ($left) <span class="tb-status tb-status-neutral ms-1">{{ trim(__('Left').' '.$s->user->last_day?->format('d M Y')) }}</span>@endif @else - @endif</td>
              @allbranches<td class="text-secondary">{{ $s->branch?->name }}</td>@endallbranches
              @foreach ($cols as $k => $label)
                @php $v = (float) $s->{$k}; @endphp
                <td class="text-end">
                  @if (in_array($k, $editable, true) && ! $s->isPaid())
                    <button type="button" class="tb-amt tb-cell {{ $v ? '' : 'is-empty' }}" data-url="{{ route('salary.cell', $s) }}" data-field="{{ $k }}" data-value="{{ $v ?: '' }}" data-label="{{ $label }} · {{ $s->user?->name }}" title="{{ __('Click to change') }}: {{ $label }}">{{ $v ? number_format($v, 2) : '·' }}</button>
                  @elseif (! $s->isPaid())
                    <a href="{{ route('salary.edit', $s) }}#{{ $k }}" class="tb-amt {{ $v ? '' : 'is-empty' }}" title="{{ __('Change on the salary page') }}: {{ $label }}">{{ $v ? number_format($v, 2) : '·' }}</a>@if (isset($auto[$k]) && $s->{$k} !== null && \App\Support\Statutory::differs($v, $auto[$k]))<i class="fa-solid fa-pen text-warning ms-1" style="font-size:.6rem" title="{{ __('Manual') }} ({{ __('automatic') }}: {{ number_format($auto[$k], 2) }})"></i>@endif
                  @else
                    <span class="{{ $v ? '' : 'text-secondary' }}">{{ $v ? number_format($v, 2) : '·' }}</span>
                  @endif
                  @if ($k === 'basic' && $days < $of)<div class="text-xs text-secondary text-nowrap" title="{{ __('Joined or left during a month: the basic salary of that month is paid by days.') }}">{{ __(':days/:of days', ['days' => $days, 'of' => $of]) }}</div>@endif
                </td>
              @endforeach
              <td class="tb-total">{{ number_format((float) $s->net_pay, 2) }}</td>
              <td class="text-center">
                @if ($s->isPaid())
                  <form method="POST" action="{{ route('salary.mark_unpaid', $s) }}" class="d-inline" data-q="{{ __('Mark as not paid? Its expense and bank record will be removed.') }}">
                    @csrf<input type="hidden" name="to" value="month">
                    <input type="checkbox" class="tb-tick" checked onchange="if (confirm(this.form.dataset.q)) this.form.submit(); else this.checked = true" aria-label="{{ __('Paid') }} · {{ $s->user?->name }}">
                  </form>
                  <span class="tb-when">{{ $s->paid_at->format('d M') }}</span>
                  <span class="tb-when tb-into" title="{{ $bankName($s->bank_account_id) }}">{{ $bankName($s->bank_account_id) }}</span>
                @else
                  <input type="checkbox" class="tb-tick" data-pay="{{ route('salary.mark_paid', $s) }}" data-name="{{ $s->user?->name }}" data-net="{{ number_format((float) $s->net_pay, 2) }}" aria-label="{{ __('Paid') }} · {{ $s->user?->name }}">
                @endif
              </td>
              <td class="text-center">
                @if ($s->isPaid())<button type="button" class="tb-act text-primary" onclick="openPDF({{ json_encode(['id' => $s->id]) }})" title="{{ __('Download payslip PDF') }}" aria-label="{{ __('Download payslip PDF') }} · {{ $s->user?->name }}"><i class="fa-solid fa-file-arrow-down"></i></button>@endif
              </td>
              <td class="text-end">
                <x-actions>
                  <a href="{{ route('salary.edit', $s) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} · {{ $s->user?->name }}"><i class="fas fa-pencil-alt"></i></a>
                  @unless ($s->isPaid())<form method="post" action="{{ route('salary.destroy', $s) }}" class="d-inline" data-confirm="{{ __('Delete this salary?') }}">@csrf<button type="submit" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>@endunless
                </x-actions>
              </td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr>
            <td class="tb-stick tb-num"></td>
            <td class="tb-stick tb-stick-2">{{ __('Total') }}</td>
            @allbranches<td></td>@endallbranches
            @foreach ($cols as $k => $label)<td class="text-end">{{ number_format($salaries->sum(fn ($s) => (float) $s->{$k}), 2) }}</td>@endforeach
            <td class="text-end">{{ number_format($salaries->sum(fn ($s) => (float) $s->net_pay), 2) }}</td>
            <td colspan="3"></td>
          </tr>
        </tfoot>
      </table>
    </div>
    @if ($missing->isNotEmpty())
      <div class="d-flex flex-wrap align-items-center gap-2 mt-3 text-sm">
        <span class="text-secondary">{{ __('No salary this month.') }}</span>
        @foreach ($missing as $t)
          <form method="POST" action="{{ route('salary.add_one', $t) }}">@csrf<input type="hidden" name="year_month" value="{{ $ym }}">
            <button type="submit" class="btn btn-sm btn-outline-primary mb-0 py-1"><i class="fa-solid fa-plus me-1"></i>{{ $t->name }}</button>
          </form>
        @endforeach
      </div>
    @endif
  </div>
</div>

{{-- Paid: which bank and when; makes the expense, the bank debit and the payslip. --}}
<div class="modal fade" id="payModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" class="modal-content" id="payForm">
      @csrf
      <input type="hidden" name="to" value="month">
      <input type="hidden" name="year_month" value="{{ $ym }}">
      @foreach ($unpaid as $s)<input type="hidden" name="salary_ids[]" value="{{ $s->id }}" data-all-id disabled>@endforeach
      <div class="modal-header"><h6 class="modal-title" data-pay-title></h6></div>
      <div class="modal-body">
        <label class="form-label" for="pay_bank">{{ __('Paid from') }}</label>
        <select class="form-select mb-3" id="pay_bank" name="bank_account_id">
          @foreach ($accounts as $acc)
            <option value="{{ $acc->id }}">{{ trim(($acc->bank?->name ?? '').' '.$acc->account_name) }}{{ $acc->account_no ? ' ('.$acc->account_no.')' : '' }}</option>
          @endforeach
          <option value="">{{ __('Cash (not from a bank account)') }}</option>
        </select>
        <label class="form-label" for="paid_date">{{ __('Payment date') }}</label>
        <input type="date" class="form-control" id="paid_date" name="paid_date" value="{{ now()->toDateString() }}" required>
        <p class="text-xs text-secondary mt-2 mb-0">{{ __('This adds the Salary expense, takes it off the bank and makes the payslip.') }}</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-sm btn-outline-secondary mb-0" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-sm bg-gradient-success mb-0">{{ __('Mark as paid') }}</button>
      </div>
    </form>
  </div>
</div>

@include('salary._pdf')
@push('scripts')
<script>
  (function () {
    var modalEl = document.getElementById('payModal'), form = document.getElementById('payForm'), title = modalEl.querySelector('[data-pay-title]');
    var modal = function () { return bootstrap.Modal.getOrCreateInstance(modalEl); };
    var opened = null;
    function allIds(on) { form.querySelectorAll('[data-all-id]').forEach(function (i) { i.disabled = !on; }); }
    document.querySelectorAll('[data-pay]').forEach(function (box) {
      box.addEventListener('change', function () {
        if (!box.checked) return;
        opened = box;
        allIds(false);
        form.action = box.dataset.pay;
        title.textContent = @json(__('Pay')) + ' ' + box.dataset.name + ' · RM ' + box.dataset.net;
        modal().show();
      });
    });
    var all = document.querySelector('[data-pay-all]');
    if (all) all.addEventListener('click', function (e) {
      e.preventDefault();
      opened = null;
      allIds(true);
      form.action = @json(route('salary.pay_selected'));
      title.textContent = all.textContent;
      modal().show();
    });
    modalEl.addEventListener('hidden.bs.modal', function () { if (opened && !form.dataset.sent) opened.checked = false; });
    form.addEventListener('submit', function () { form.dataset.sent = '1'; });

    // Find / show filter, like Monthly Account.
    var rows = Array.prototype.slice.call(document.querySelectorAll('#salary-sheet tbody tr'));
    function filter() {
      var q = document.getElementById('find').value.trim().toLowerCase(), show = document.getElementById('show').value;
      rows.forEach(function (tr) {
        var paid = tr.dataset.paid === '1';
        tr.style.display = (!q || tr.dataset.name.indexOf(q) !== -1) && (show === 'all' || (show === 'paid') === paid) ? '' : 'none';
      });
    }
    document.getElementById('find').addEventListener('input', filter);
    document.getElementById('show').addEventListener('change', filter);

    // Click an amount to change it.
    document.querySelectorAll('.tb-cell').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        a.classList.add('is-saving');
        var v = prompt(a.dataset.label + ' (RM)', a.dataset.value || '');
        if (v === null) { a.classList.remove('is-saving'); return; }
        v = v.trim();
        if (v !== '' && (isNaN(+v) || +v < 0)) { alert(@json(__('Please enter an amount of 0 or more.'))); return; }
        var body = new FormData();
        body.append('_token', @json(csrf_token()));
        body.append('field', a.dataset.field);
        body.append('value', v);
        fetch(a.dataset.url, { method: 'POST', body: body, headers: { Accept: 'application/json' } })
          .then(function (r) { if (!r.ok) throw r; location.reload(); })
          .catch(function () { alert(@json(__('Could not save. Please try again.'))); });
      });
    });
  })();
</script>
@endpush
@endsection
