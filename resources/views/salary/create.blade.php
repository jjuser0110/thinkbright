@extends('layouts.app')

@php
  $salary = $salary ?? null;
  $paid = (bool) $salary?->isPaid();
  $val = fn (string $k) => old($k, $salary?->{$k});
  $back = $salary ? route('salary.run', ['month' => sprintf('%04d-%02d', $salary->year, $salary->month)])
      : (request('month') ? route('salary.run', ['month' => request('month')]) : route('salary.index'));
  $config = \App\Support\Statutory::config($salary?->user, $salary ? \Carbon\Carbon::create((int) $salary->year, (int) $salary->month, 1) : null);
@endphp

@section('title', $salary ? __('Edit salary') : __('Add salary'))

@section('body')
<x-page-header :title="$salary ? __('Edit salary') : __('Add salary')" :subtitle="$salary?->user?->name" />
<form method="post" id="salary-form" action="{{ $salary ? route('salary.update', $salary) : route('salary.store') }}">
  @csrf
  <div class="row g-4 tb-form-layout">
    <div class="col-lg-8">
      <div class="card mb-4">
        <div class="tb-card-head">
          <h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-user"></i>{{ __('Teacher & month') }}</h2>
          @if ($salary && ! $paid)<button type="button" class="btn btn-link btn-sm text-secondary p-0 mb-0" id="refresh-btn"><i class="fa-solid fa-rotate me-1"></i>{{ __('Refresh basic & commission') }}</button>@endif
        </div>
        <div class="card-body">
          @if ($paid)<x-alert type="warning" :dismissible="false" class="mb-3">{{ __('This salary is paid. Saving a change also changes its expense and bank record.') }}</x-alert>@endif
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label" for="user_id">{{ __('Teacher') }}</label>
              <select name="user_id" id="user_id" class="form-select" required>
                @foreach ($teacher as $user)<option value="{{ $user->id }}" @selected((string) old('user_id', $salary?->user_id) === (string) $user->id)>{{ $user->name }}</option>@endforeach
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="year_month">{{ __('Payment month') }}</label>
              <input type="month" class="form-control @error('year_month') is-invalid @enderror" id="year_month" name="year_month" value="{{ old('year_month', $salary->year_month ?? request('month', now()->format('Y-m'))) }}" max="{{ max(now()->format('Y-m'), $salary->year_month ?? '') }}" required>
              @error('year_month')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
              <label class="form-label" for="payment_date">{{ __('Payment date') }}</label>
              <input type="date" class="form-control" id="payment_date" name="payment_date" value="{{ old('payment_date', $salary->payment_date ?? now()->toDateString()) }}" required>
            </div>
            <div class="col-12 text-xs text-secondary mt-2" id="prefill-info"></div>
          </div>
        </div>
      </div>

      @foreach ([
        ['fa-coins', __('Earnings'), ['basic' => __('Basic'), 'commission' => __('Teaching commission'), 'handling_commission' => __('Handling commission'), 'allowances' => __('Allowance'), 'overtime' => __('Overtime'), 'extra' => __('Bonus'), 'reimbursement' => __('Claims (reimbursement)')]],
        ['fa-minus', __('Other deductions'), ['income_tax' => __('Income tax (PCB)'), 'advance' => __('Advance')]],
      ] as [$icon, $heading, $fields])
        <div class="card mb-4">
          <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid {{ $icon }}"></i>{{ $heading }} (RM)</h2></div>
          <div class="card-body">
            <div class="row g-3">
              @foreach ($fields as $k => $label)
                <div class="col-md-4">
                  <label class="form-label" for="{{ $k }}">{{ $label }}</label>
                  <input type="text" inputmode="decimal" pattern="[0-9]*\.?[0-9]*" class="form-control tb-num @error($k) is-invalid @enderror" id="{{ $k }}" name="{{ $k }}" value="{{ $val($k) }}" autocomplete="off">
                </div>
              @endforeach
            </div>
          </div>
        </div>
        @if ($loop->first)
        <div class="card mb-4">
          <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-building-columns"></i>{{ __('Contributions (RM)') }}</h2></div>
          <div class="card-body">
            <table class="tb-contrib">
              <thead><tr><th></th><th>{{ __('Employee') }}</th><th>{{ __('Employer') }}</th></tr></thead>
              <tbody>
                @foreach (['EPF' => ['epf', 'employer_epf'], 'SOCSO' => ['socso', 'employer_socso'], 'EIS' => ['employee_s_p', 'employer_s_p']] as $name => $pair)
                  <tr>
                    <th scope="row" class="align-top pt-3">{{ __($name) }}</th>
                    @foreach ($pair as $i => $f)
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <input type="text" inputmode="decimal" pattern="[0-9]*\.?[0-9]*" class="form-control tb-num @error($f) is-invalid @enderror" id="{{ $f }}" name="{{ $f }}" value="{{ $val($f) }}" autocomplete="off" aria-label="{{ __($name) }} {{ $i ? __('Employer') : __('Employee') }}">
                          <span class="text-sm text-secondary text-nowrap" style="min-width:2.75rem" data-rate="{{ $f }}"></span>
                        </div>
                        <div class="text-xs text-nowrap mt-1 d-none" data-manual="{{ $f }}"><span class="tb-status tb-status-warning">{{ __('Manual') }}</span>
                          <a href="#" data-use-auto="{{ $f }}" class="ms-1">{{ __('Use auto') }}</a></div>
                      </td>
                    @endforeach
                  </tr>
                @endforeach
              </tbody>
            </table>
            <p class="text-sm text-warning mt-2 mb-0 d-none" data-typed-note>{{ __('60 or older: the rates are different, please type them yourself.') }}</p>
          </div>
        </div>
        @endif
      @endforeach

      <div class="card">
        <div class="card-body">
          <label class="form-label" for="remarks">{{ __('Remarks') }}</label>
          <textarea class="form-control" id="remarks" name="remarks" rows="3">{{ $val('remarks') }}</textarea>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card tb-summary-card" id="salary-summary">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Summary') }} (RM)</h2></div>
        <div class="card-body">
          @php $line = fn ($label, $key, $class = '') => '<div class="d-flex justify-content-between gap-3 '.$class.'"><span class="text-secondary">'.e($label).'</span><strong data-sum="'.$key.'">0.00</strong></div>'; @endphp
          <div class="tb-summary text-sm">
            {!! $line(__('Gross pay'), 'gross_pay') !!}
            {!! $line(__('Bonus'), 'extra') !!}
            {!! $line(__('Claims (reimbursement)'), 'reimbursement') !!}
            {!! $line('− '.__('EPF'), 'epf') !!}
            {!! $line('− '.__('SOCSO'), 'socso') !!}
            {!! $line('− '.__('EIS'), 'employee_s_p') !!}
            {!! $line('− '.__('Income tax (PCB)'), 'income_tax') !!}
            {!! $line('− '.__('Advance'), 'advance') !!}
          </div>
          <div class="d-flex justify-content-between align-items-baseline border-top mt-2 pt-2"><span class="font-weight-bold">{{ __('Net pay') }}</span><span class="h5 mb-0 text-success" data-sum="net_pay">0.00</span></div>
          <p class="tb-overline mt-3 mb-1">{{ __('Employer') }}</p>
          <div class="tb-summary text-sm">
            {!! $line(__('EPF'), 'employer_epf') !!}
            {!! $line(__('SOCSO'), 'employer_socso') !!}
            {!! $line(__('EIS'), 'employer_s_p') !!}
            {!! $line(__('Employer contributions'), 'total_contribution') !!}
            {!! $line(__('Company cost'), 'employer_total_paid') !!}
          </div>
          <p class="tb-help mb-0 d-none" data-cost-note>{{ __('Company cost does not include the bonus and claims.') }}</p>
          <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
            <a class="btn btn-outline-secondary mb-0" href="{{ $back }}">{{ __('Back') }}</a>
            <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>
@include('salary._statutory_js')
@push('scripts')
<script>
  (function () {
    var form = document.getElementById('salary-form'), info = document.getElementById('prefill-info');
    var EARN = @json(\App\Support\Statutory::EARNINGS), STAT = @json(\App\Support\Statutory::FIELDS);
    var isNew = @json(! $salary), paid = @json($paid), config = @json($config), typed = @json((bool) old('year_month'));
    var manual = {};   // amounts typed by hand: these do not follow the earnings
    var el = function (k) { return document.getElementById(k); };
    var num = function (k) { return +el(k).value || 0; };
    function autoAmounts() { var a = {}; EARN.forEach(function (k) { a[k] = num(k); }); return tbStatutory(a, config); }
    // The rate shown beside each amount.
    function rateOf(k) {
      var g = k.indexOf('epf') !== -1 ? 'epf' : (k.indexOf('socso') !== -1 ? 'socso' : 'sip'), side = k.indexOf('employer') === 0 ? 'employer' : 'employee';
      if (!config.on[g]) return @json(__('Off'));
      if (config.typed.indexOf(g) !== -1) return '';
      var high = k === 'employer_epf' && num('basic') + num('commission') + num('handling_commission') + num('allowances') > 5000;
      return config[g + '_' + side + (high ? '_high' : '')] + '%';
    }
    var differs = function (k, auto) { return k in auto && Math.abs(num(k) - auto[k]) > 0.004; };

    function show() {
      var auto = autoAmounts();
      STAT.forEach(function (k) {
        if (k in auto && !manual[k]) el(k).value = auto[k].toFixed(2);
        document.querySelector('[data-manual="' + k + '"]').classList.toggle('d-none', !manual[k] || !differs(k, auto));
        document.querySelector('[data-rate="' + k + '"]').textContent = rateOf(k);
      });
      document.querySelector('[data-typed-note]').classList.toggle('d-none', !config.typed.length);
      // The same totals as Salary::fillTotals(), which works them out again when saving.
      var t = {};
      EARN.concat(STAT, ['reimbursement', 'income_tax', 'advance']).forEach(function (k) { t[k] = num(k); });
      t.gross_pay = t.basic + t.overtime + t.commission + t.handling_commission + t.allowances;
      t.net_pay = t.gross_pay - t.epf - t.socso - t.employee_s_p - t.advance - t.income_tax + t.reimbursement + t.extra;
      t.total_contribution = t.employer_epf + t.employer_socso + t.employer_s_p;
      t.employer_total_paid = t.gross_pay + t.total_contribution;
      document.querySelectorAll('#salary-summary [data-sum]').forEach(function (c) {
        c.textContent = t[c.dataset.sum].toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      });
      document.querySelector('[data-cost-note]').classList.toggle('d-none', !(t.extra + t.reimbursement));
    }

    // Saved amounts that are not the automatic ones stay as they are; a paid salary never changes by itself.
    (function () {
      var auto = autoAmounts();
      STAT.forEach(function (k) { manual[k] = paid || (el(k).value !== '' && differs(k, auto)); });
    })();
    form.addEventListener('input', function (e) {
      if (STAT.indexOf(e.target.id) !== -1) manual[e.target.id] = true;
      show();
    });
    form.addEventListener('change', function (e) {   // emptied: back to automatic (type 0 for none)
      if (STAT.indexOf(e.target.id) !== -1 && e.target.value === '' && !paid) { manual[e.target.id] = false; show(); }
    });
    form.addEventListener('click', function (e) {
      var a = e.target.closest('[data-use-auto]');
      if (!a) return;
      e.preventDefault();
      el(a.dataset.useAuto).value = autoAmounts()[a.dataset.useAuto].toFixed(2);
      manual[a.dataset.useAuto] = paid;
      show();
    });

    // The teacher's basic, commission of that month, and usual allowance and tax.
    var asked = 0;
    function prefill() {
      if (!el('user_id').value || !el('year_month').value) return;
      var n = ++asked;
      fetch(@json(route('salary.prefill')) + '?user_id=' + encodeURIComponent(el('user_id').value) + '&year_month=' + encodeURIComponent(el('year_month').value), { headers: { Accept: 'application/json' } })
        .then(function (r) { if (!r.ok) throw r; return r.json(); })
        .then(function (d) {
          if (n !== asked) return;   // another teacher was chosen meanwhile
          ['basic', 'commission', 'handling_commission'].forEach(function (k) { el(k).value = d[k]; });
          if (isNew) ['allowances', 'income_tax'].forEach(function (k) { el(k).value = (d.fixed || {})[k] || ''; });
          config = d.rates;
          if (isNew) STAT.forEach(function (k) { manual[k] = false; el(k).value = ''; });
          info.textContent = d.message;
          show();
        })
        .catch(function () { info.textContent = @json(__('Could not load this teacher\'s pay. Please type it.')); });
    }
    if (isNew) {
      el('user_id').addEventListener('change', prefill);
      el('year_month').addEventListener('change', prefill);
      if (!typed) prefill();
    } else if (el('refresh-btn')) {
      el('refresh-btn').addEventListener('click', prefill);
    }
    show();
  })();
</script>
@endpush
@endsection
