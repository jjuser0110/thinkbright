@extends('layouts.app')

@section('title', __('Monthly Account').' · '.$account_month->month.'/'.$account_month->year)

@php
  // Bill columns: field => [short heading, full name used in tooltips and the parent message].
  $cols = [
    'tuition' => ['Tuition', 'Tuition Fees'],
    'tuition_extra' => ['TT Add', 'TT Add'],
    'one_to_one' => ['1-to-1', '1-to-1 Class'],
    'secondary' => ['Sec Class', 'Secondary Class'],
    'food' => ['B&L', 'Bath & Lunch'],
    'bath' => ['Bath', 'Bath'],
    'lunch' => ['Lunch', 'Lunch'],
    'tea_break' => ['Tea', 'Tea Break'],
    'transport' => ['Trans', 'Transport'],
    'transport_extra' => ['Trans Add', 'Transport Add'],
    'deposit' => ['Deposit', 'Deposit'],
    'material' => ['Material', 'Material'],
    'registration' => ['Register', 'Registration'],
    'extra' => ['Extra', 'Extra'],
    'extra_2' => ['Extra 2', 'Extra 2'],
    // Deductions the services could not take (service stopped, or more than this month), off the total.
    'credit' => ['Credit', __('Credit (deductions carried)')],
  ];
  // TT Add / Trans Add are typed each month: the tooltip shows the Fee Setting price as a reference.
  foreach (['tuition_extra' => 'tt_add', 'transport_extra' => 'transport_add'] as $field => $key) {
    $cols[$field][1] .= ' · RM' . number_format(\App\Models\Setting::extraFee($key), 2) . (\App\Models\Setting::extraMode($key) === 'month' ? ' / month' : ' / day');
  }
  $accounts = $account_month->accounts;
  // How each amount was worked out (days present, lessons, cancelled dates), for the parent message.
  $details = $accounts->filter(fn ($a) => $a->student)->mapWithKeys(fn ($a) => [
      $a->id => \App\Support\FeeBreakdown::for($a->student, (int) $account_month->year, (int) $account_month->month),
  ]);
  // Bath & Lunch, Bath, Lunch and Tea break are saved together in the bill's food amount: one column each here.
  $foodParts = $accounts->mapWithKeys(fn ($a) => [$a->id => \App\Support\FeeBreakdown::foodParts($a, $details[$a->id] ?? null)]);
  $foodCols = ['food' => 'bath_lunch', 'bath' => 'bath', 'lunch' => 'lunch', 'tea_break' => 'tea_break'];
  $amount = fn ($a, $field) => isset($foodCols[$field]) ? ($foodParts[$a->id][$foodCols[$field]] ?? null) : ($field === 'credit' ? -(float) $a->credit : $a->{$field});
  // Every column shows. "Hide empty columns" can hide the ones nobody uses this month.
  $used = collect($cols)->keys()->filter(fn ($c) => $accounts->contains(fn ($a) => (float) $amount($a, $c) != 0))->all();
  $always = ['tuition', 'food', 'transport'];
  $num = fn ($v) => ($v === null || (float) $v == 0.0) ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
  $header = $account_month->branch?->displayName() ?? \App\Models\Branch::DEFAULT_DISPLAY_NAME;
  // Parent phone for WhatsApp: digits only, Malaysian numbers starting with 0 get 60 in front.
  $waPhone = function ($phone) {
      $d = preg_replace('/\D+/', '', (string) $phone);
      if ($d === '') return '';
      return str_starts_with($d, '0') ? '6'.$d : $d;
  };
  // Brothers and sisters (same parent phone) get one message together.
  $families = $accounts->groupBy(fn ($a) => $waPhone($a->student?->parent_contact) ?: 'row'.$a->id);
  $monthName = \Carbon\Carbon::create((int) $account_month->year, (int) $account_month->month, 1)->format('F Y');
  // Amounts that come from the student's enrolment are changed on the student's form; the rest are typed here.
  $fromStudent = ['tuition' => 'services', 'food' => 'services', 'bath' => 'services', 'lunch' => 'services', 'tea_break' => 'services', 'transport' => 'services', 'one_to_one' => 'one-to-one', 'secondary' => 'secondary'];
  if (! \App\Models\SecondaryClass::ready()) {
      unset($cols['secondary']);
  }
  if (! \App\Support\BillRefresh::tracksCredit()) {
      unset($cols['credit']);
  }
@endphp

@include('layouts.partials.sheet_css')
@push('styles')
<style>
  .tb-optional.tb-hidden { display: none; }
  .tb-copied { position: fixed; bottom: 1.5rem; left: 50%; transform: translateX(-50%); z-index: 2000; }
</style>
@endpush

@section('body')
<x-page-header :title="__('Account').' '.$account_month->month.'/'.$account_month->year" :subtitle="\App\Support\BranchContext::viewingAll() ? $account_month->branch?->name : null">
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-sm btn-outline-secondary mb-0" id="toggle-cols"
      data-show="{{ __('Show all columns') }}" data-hide="{{ __('Hide empty columns') }}">{{ __('Hide empty columns') }}</button>
    @if (\App\Support\BillRefresh::isPast($account_month))
    <form method="POST" action="{{ route('account_month.apply_fees', $account_month) }}" data-confirm="{{ __('Refresh all UNPAID rows from current enrolment (daycare, bath & lunch, transport, 1-to-1, classes)? Paid rows are not changed.') }}">
      @csrf
      <button type="submit" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>{{ __('Apply enrolment fees') }}</button>
    </form>
    @endif
  </div>
</x-page-header>

<div class="tb-stats" id="summary">
  @foreach ([['students', __('Students'), 'fa-users', ''], ['billed', __('Billed'), 'fa-file-invoice', ''], ['paid', __('Paid'), 'fa-check', 'text-success'], ['unpaid', __('Unpaid'), 'fa-hourglass-half', 'text-danger'], ['notsent', __('Not sent yet'), 'fa-paper-plane', 'text-warning']] as [$key, $label, $icon, $color])
    <div class="tb-stat"><div class="tb-stat-head"><span class="tb-stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span><span class="tb-stat-label">{{ $label }}</span></div>
      <div class="tb-stat-value {{ $color }}" data-sum="{{ $key }}">-</div>
    </div>
  @endforeach
</div>

<div class="card">
  <div class="card-body p-3">
    <div class="d-flex flex-wrap gap-2 mb-3">
      <input type="search" class="form-control form-control-sm" style="max-width:16rem" id="find" placeholder="{{ __('Find student...') }}" aria-label="{{ __('Find student') }}">
      <select class="form-select form-select-sm" style="max-width:12rem" id="show" aria-label="{{ __('Show') }}">
        <option value="all">{{ __('All students') }}</option>
        <option value="unpaid">{{ __('Unpaid') }}</option>
        <option value="notsent">{{ __('Not sent yet') }}</option>
        <option value="paid">{{ __('Paid') }}</option>
      </select>
      <span class="text-xs text-secondary align-self-center">{{ __('Click an amount to change it. Daycare, bath, lunch, tea break, transport and 1-to-1 open the student\'s form; unpaid bills update by themselves.') }}</span>
    </div>

    <div class="tb-bill-wrap">
      <table class="table tb-bill mb-0" id="bill">
        <thead>
          <tr>
            <th class="tb-stick tb-num text-center">#</th>
            <th class="tb-stick tb-stick-2">{{ __('Student') }}</th>
            @foreach ($cols as $field => [$short, $full])
              <th class="text-end {{ in_array($field, $always) || in_array($field, $used) ? '' : 'tb-optional' }}" data-col="{{ $field }}" title="{{ $full }}">{{ $short }}</th>
            @endforeach
            <th class="text-end">{{ __('Total') }}</th>
            <th class="text-center">{{ __('Sent') }}</th>
            <th class="text-center">{{ __('Paid') }}</th>
            <th>{{ __('Remarks') }}</th>
            <th class="text-center">{{ __('Receipt') }}</th>
            <th class="text-center">{{ __('Copy') }}</th>
            <th class="no-sort text-end">{{ __('Action') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($accounts as $i => $a)
            @php $s = $a->student; @endphp
            <tr id="row-{{ $a->id }}" data-id="{{ $a->id }}" class="{{ $a->paid ? 'tb-paid' : '' }}"
                data-name="{{ mb_strtolower(($s?->name ?? '').' '.($s?->c_name ?? '')) }}"
                data-student="{{ $s?->name }}" data-phone="{{ $waPhone($s?->parent_contact) }}"
                data-family="{{ $waPhone($s?->parent_contact) ?: 'row'.$a->id }}">
              <td class="tb-stick tb-num text-center text-secondary">{{ $i + 1 }}</td>
              <td class="tb-stick tb-stick-2">
                @if ($s)<a href="{{ route('student.show', $s) }}" class="text-body font-weight-bold">{{ $s->name }}</a>@if ($s->c_name) <span class="text-secondary">{{ $s->c_name }}</span>@endif
                  @if (($families[$waPhone($s->parent_contact) ?: 'row'.$a->id] ?? collect())->count() > 1)
                    <i class="fa-solid fa-children text-info ms-1" title="{{ __('Has brother or sister here: one message for the family') }}"></i>
                  @endif
                @else - @endif
              </td>
              @foreach ($cols as $field => [$short, $full])
                <td class="text-end {{ in_array($field, $always) || in_array($field, $used) ? '' : 'tb-optional' }}" data-col="{{ $field }}">
                  @php
                    $v = $num($amount($a, $field));
                    // Single lunches / tea breaks: the dates under the amount (all of them when you point at it).
                    $meals = $v !== '' && in_array($field, ['lunch', 'tea_break'], true) ? collect($details[$a->id][$field]['meals'] ?? []) : collect();
                  @endphp
                  @if ($field === 'credit')
                    @php $why = collect($details[$a->id]['unused'] ?? [])->map(fn ($u) => $u['label'].' -RM'.number_format($u['amount'], 2))
                      ->when((float) $a->credit_in > 0, fn ($c) => $c->push(__('From earlier bills').' -RM'.number_format((float) $a->credit_in, 2)))
                      ->when((float) $a->credit_left > 0, fn ($c) => $c->push(__('Left for the next bill').' RM'.number_format((float) $a->credit_left, 2))); @endphp
                    <span class="tb-amt {{ $v === '' ? 'is-empty' : '' }}" data-field="credit" data-value="{{ $v }}" data-why="{{ $why->implode(' · ') }}" title="{{ $full }}{{ $why->isNotEmpty() ? ': '.$why->implode(' · ') : '' }}">{{ $v === '' ? '·' : number_format((float) $v, 2) }}</span>
                  @elseif (isset($fromStudent[$field]) && $s)
                    <a href="{{ route('student.edit', $s) }}#{{ $fromStudent[$field] }}" class="tb-amt {{ $v === '' ? 'is-empty' : '' }}" data-field="{{ $field }}" data-value="{{ $v }}" title="{{ __('Change in the student\'s form') }}: {{ $full }}">{{ $v === '' ? '·' : number_format((float) $v, 2) }}</a>
                    @if ($meals->isNotEmpty())<span class="tb-when" title="{{ $meals->map(fn ($m) => $m['date'].' RM'.number_format($m['price'], 2))->implode(', ') }}">{{ $meals->count() > 2 ? $meals->count().' '.__('days') : $meals->pluck('date')->implode(', ') }}</span>@endif
                  @else
                    <button type="button" class="tb-amt {{ $v === '' ? 'is-empty' : '' }}" data-field="{{ $field }}" data-value="{{ $v }}" data-edit title="{{ __('Click to change') }}: {{ $full }}" aria-label="{{ $full }} · {{ $s?->name }}">{{ $v === '' ? '·' : number_format((float) $v, 2) }}</button>
                  @endif
                </td>
              @endforeach
              <td class="tb-total" data-total>{{ number_format((float) $a->total, 2) }}</td>
              <td class="text-center">
                <input type="checkbox" class="tb-tick" data-field="sent" @checked($a->sent) aria-label="{{ __('Sent') }} · {{ $s?->name }}">
                <span class="tb-when" data-when="sent">{{ $a->sent ? \Carbon\Carbon::parse($a->sent)->format('d M') : '' }}</span>
              </td>
              <td class="text-center">
                <input type="checkbox" class="tb-tick" data-field="paid" @checked($a->paid) aria-label="{{ __('Paid') }} · {{ $s?->name }}">
                <span class="tb-when" data-when="paid">{{ $a->paid ? \Carbon\Carbon::parse($a->paid)->format('d M') : '' }}</span>
                <span class="tb-when tb-into" data-paid-into title="{{ $a->paidIntoLabel() }}">{{ $a->paidIntoShort() }}</span>
              </td>
              <td><input type="text" class="tb-remarks" data-field="remarks" value="{{ $a->remarks }}" title="{{ $a->remarks }}" maxlength="255" aria-label="{{ __('Remarks') }} · {{ $s?->name }}"></td>
              <td class="text-center text-nowrap">
                <button type="button" class="tb-act text-primary {{ $a->paid ? '' : 'd-none' }}" data-receipt title="{{ __('Download receipt') }}{{ $a->paid && $a->receipt_no ? ' '.$a->receipt_no : '' }}" aria-label="{{ __('Download receipt') }} · {{ $s?->name }}"><i class="fa-solid fa-file-arrow-down"></i></button>
                <span class="d-none" data-receipt-no>{{ $a->paid ? $a->receipt_no : '' }}</span>
              </td>
              <td class="text-center text-nowrap">
                <button type="button" class="tb-act" data-copy title="{{ __('Copy message') }}"><i class="fa-solid fa-copy"></i></button>
              </td>
              <td class="text-end">
                <x-actions><form method="post" action="{{ route('account_month.destroy_specific_acc', $a) }}" class="d-inline" data-confirm="{{ __('Remove this student from this month?') }}">@csrf<button type="submit" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form></x-actions>
              </td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr>
            <td class="tb-stick tb-num"></td>
            <td class="tb-stick tb-stick-2">{{ __('Total') }}</td>
            @foreach ($cols as $field => $x)
              <td class="text-end {{ in_array($field, $always) || in_array($field, $used) ? '' : 'tb-optional' }}" data-col="{{ $field }}" data-foot="{{ $field }}"></td>
            @endforeach
            <td class="text-end" data-foot="total"></td>
            <td colspan="6"></td>
          </tr>
        </tfoot>
      </table>
    </div>
    @if ($accounts->isEmpty())
      <p class="text-sm text-secondary mt-3 mb-0">{{ __('No students in this month yet.') }}</p>
    @endif
  </div>
</div>

{{-- Ticking Paid asks where the money went. --}}
<div class="modal fade" id="payModal" tabindex="-1" aria-labelledby="payTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form class="modal-content" id="payForm">
      <div class="modal-header py-2"><h6 class="modal-title" id="payTitle">{{ __('Payment received') }}</h6></div>
      <div class="modal-body">
        <p class="text-sm mb-2"><strong data-pay-student></strong> · RM <span data-pay-total></span></p>
        <label class="form-label text-xs mb-1" for="pay-date">{{ __('Date paid') }}</label>
        <input type="date" class="form-control form-control-sm mb-2" id="pay-date" required max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}">
        <label class="form-label text-xs mb-1" for="pay-into">{{ __('Paid into') }}</label>
        <select class="form-select form-select-sm mb-2" id="pay-into">
          @foreach ($bankAccounts as $b)<option value="{{ $b->id }}">{{ trim(($b->bank?->name ?? '').' '.$b->account_name) }}{{ $b->account_no ? ' ('.$b->account_no.')' : '' }}</option>@endforeach
          <option value="">{{ __('Cash (kept, not in a bank account)') }}</option>
        </select>
        <label class="form-label text-xs mb-1" for="pay-method">{{ __('How') }}</label>
        <select class="form-select form-select-sm mb-2" id="pay-method">
          @foreach (\App\Models\Account::METHODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach
        </select>
        <label class="form-label text-xs mb-1" for="pay-ref">{{ __('Reference (optional)') }}</label>
        <input type="text" class="form-control form-control-sm" id="pay-ref" maxlength="100">
        <p class="text-xs text-secondary mt-2 mb-0">{{ __('Saves the receipt and adds the money to that bank account.') }}</p>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-sm btn-outline-secondary mb-0" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-sm bg-gradient-success mb-0">{{ __('Mark as paid') }}</button>
      </div>
    </form>
  </div>
</div>

<div class="tb-copied alert alert-success text-white py-2 px-3 d-none" id="copied" role="status">{{ __('Message copied. Paste it in WhatsApp.') }}</div>
@endsection

@push('scripts')
<script>
(function () {
  var saveUrl = @json(route('account_month.cell', $account_month));
  var token = document.querySelector('meta[name="csrf-token"]').content;
  var cols = @json(collect($cols)->map(fn ($c) => $c[1]));
  var month = @json($monthName);
  var details = @json($details);
  // Names used in the parent message (the rest use the full column name).
  var msgLabels = { credit: 'Credit', tuition: 'Tuition', food: 'Bath & Lunch', one_to_one: '1 to 1 Tuition', tuition_extra: 'TT Add', transport_extra: 'Transport Add' };
  var header = @json($header);
  var table = document.getElementById('bill');
  var rows = Array.prototype.slice.call(table.tBodies[0].rows);

  function money(v) { return (Math.round((parseFloat(v) || 0) * 100) / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  // ---------------------------------------------------------------- totals
  function refreshTotals() {
    var sums = {}, s = { students: 0, billed: 0, paid: 0, paidCount: 0, unpaid: 0, unpaidCount: 0, notsent: 0 };
    Object.keys(cols).forEach(function (c) { sums[c] = 0; });
    rows.forEach(function (tr) {
      var total = 0;
      tr.querySelectorAll('.tb-amt').forEach(function (i) { var v = parseFloat(i.dataset.value) || 0; sums[i.dataset.field] += v; total += v; });
      s.students++; s.billed += total;
      if (tr.querySelector('[data-field="paid"]').checked) { s.paid += total; s.paidCount++; }
      else if (total > 0) { s.unpaid += total; s.unpaidCount++; }
      if (!tr.querySelector('[data-field="sent"]').checked && total > 0) s.notsent++;
    });
    var grand = 0;
    Object.keys(sums).forEach(function (c) { grand += sums[c]; table.querySelector('[data-foot="' + c + '"]').textContent = sums[c] ? money(sums[c]) : ''; });
    table.querySelector('[data-foot="total"]').textContent = money(grand);
    var put = function (k, t) { document.querySelector('[data-sum="' + k + '"]').textContent = t; };
    put('students', s.students);
    put('billed', 'RM ' + money(s.billed));
    put('paid', 'RM ' + money(s.paid) + ' (' + s.paidCount + ')');
    put('unpaid', 'RM ' + money(s.unpaid) + ' (' + s.unpaidCount + ')');
    put('notsent', s.notsent);
  }

  // ---------------------------------------------------------------- saving
  function save(input, value) {
    var tr = input.closest('tr');
    input.classList.remove('is-saved', 'is-error');
    input.classList.add('is-saving');
    return fetch(saveUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ account_id: tr.dataset.id, field: input.dataset.field, value: value })
    }).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (d) {
      input.classList.remove('is-saving');
      input.classList.add('is-saved');
      setTimeout(function () { input.classList.remove('is-saved'); }, 1200);
      tr.querySelector('[data-total]').textContent = money(d.total);
      tr.querySelector('[data-when="paid"]').textContent = d.paid ? d.paid.slice(0, 6) : '';
      tr.querySelector('[data-when="sent"]').textContent = d.sent ? d.sent.slice(0, 6) : '';
      tr.classList.toggle('tb-paid', !!d.paid);
      // Paid: the receipt is ready to download.
      tr.querySelector('[data-receipt]').classList.toggle('d-none', !d.paid);
      tr.querySelector('[data-receipt-no]').textContent = d.receipt_no || ''; tr.querySelector('[data-receipt]').title = @json(__('Download receipt')) + ' ' + (d.receipt_no || '');
      var into = tr.querySelector('[data-paid-into]'); into.textContent = d.paid_into_short || ''; into.title = d.paid_into || '';
      tr.dataset.paid = d.paid ? '1' : '';
      refreshTotals();
    }).catch(function () {
      input.classList.remove('is-saving');
      input.classList.add('is-error');
      alert(@json(__('Could not save. Please check the number and try again.')));
    });
  }

  table.addEventListener('change', function (e) {
    var i = e.target;
    if (!i.dataset.field) return;
    if (i.dataset.field === 'paid' && i.checked) { i.checked = false; askPayment(i); return; }
    if (i.type === 'checkbox') save(i, i.checked ? 'yes' : 'no');
    else save(i, i.value.trim());
  });

  // ---------------------------------------------------------------- paid: where did the money go?
  var payModalEl = document.getElementById('payModal'), payTick = null;
  var payModal = window.bootstrap ? new bootstrap.Modal(payModalEl) : null;
  var lastInto = localStorage.getItem('tb-paid-into'), lastHow = localStorage.getItem('tb-paid-method');
  function askPayment(tick) {
    payTick = tick;
    var tr = tick.closest('tr');
    payModalEl.querySelector('[data-pay-student]').textContent = tr.dataset.student;
    payModalEl.querySelector('[data-pay-total]').textContent = tr.querySelector('[data-total]').textContent;
    var into = document.getElementById('pay-into');
    if (lastInto !== null && into.querySelector('option[value="' + lastInto + '"]')) into.value = lastInto;
    if (lastHow) document.getElementById('pay-method').value = lastHow;
    document.getElementById('pay-ref').value = '';
    if (payModal) payModal.show(); else payModalEl.style.display = 'block';
  }
  document.getElementById('payForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var tick = payTick, tr = tick.closest('tr');
    var body = { account_id: tr.dataset.id, paid_date: document.getElementById('pay-date').value,
      bank_account_id: document.getElementById('pay-into').value, paid_method: document.getElementById('pay-method').value,
      paid_ref: document.getElementById('pay-ref').value };
    localStorage.setItem('tb-paid-into', body.bank_account_id);
    localStorage.setItem('tb-paid-method', body.paid_method);
    lastInto = body.bank_account_id; lastHow = body.paid_method;
    fetch(@json(route('account_month.pay', $account_month)), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(body)
    }).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (d) {
      tick.checked = true;
      tr.querySelector('[data-when="paid"]').textContent = d.paid ? d.paid.slice(0, 6) : '';
      var into = tr.querySelector('[data-paid-into]'); into.textContent = d.paid_into_short || ''; into.title = d.paid_into || '';
      tr.querySelector('[data-receipt]').classList.remove('d-none');
      tr.querySelector('[data-receipt-no]').textContent = d.receipt_no || ''; tr.querySelector('[data-receipt]').title = @json(__('Download receipt')) + ' ' + (d.receipt_no || '');
      tr.classList.add('tb-paid');
      if (payModal) payModal.hide(); else payModalEl.style.display = 'none';
      refreshTotals();
    }).catch(function () { alert(@json(__('Could not save. Please check the number and try again.'))); });
  });

  // Extra amounts (deposit, material, ...): click, type the new amount, saved.
  table.addEventListener('click', function (e) {
    var b = e.target.closest('[data-edit]');
    if (!b) return;
    var name = b.closest('tr').dataset.student;
    var v = window.prompt(cols[b.dataset.field] + ' · ' + name + '\n' + @json(__('New amount (empty = none):')), b.dataset.value);
    if (v === null) return;
    v = v.trim();
    if (v !== '' && isNaN(parseFloat(v))) { alert(@json(__('Please enter a number.'))); return; }
    save(b, v).then(function () {
      if (b.classList.contains('is-error')) return;
      b.dataset.value = v === '' ? '' : String(parseFloat(v));
      b.textContent = v === '' ? '·' : money(v);
      b.classList.toggle('is-empty', v === '');
      refreshTotals();
    });
  });

  // Enter = same column, next student shown (Shift+Enter = previous).
  table.addEventListener('keydown', function (e) {
    var i = e.target;
    if (e.key !== 'Enter' || !i.dataset.field || i.type === 'checkbox') return;
    e.preventDefault();
    var shown = rows.filter(function (tr) { return tr.style.display !== 'none'; });
    var at = shown.indexOf(i.closest('tr')) + (e.shiftKey ? -1 : 1);
    var next = shown[at] && shown[at].querySelector('[data-field="' + i.dataset.field + '"]');
    if (next) { next.focus(); next.select && next.select(); }
    else i.blur();
  });

  // ---------------------------------------------------------------- find and filter
  function filter() {
    var q = document.getElementById('find').value.trim().toLowerCase();
    var show = document.getElementById('show').value;
    rows.forEach(function (tr) {
      var paid = tr.querySelector('[data-field="paid"]').checked;
      var sent = tr.querySelector('[data-field="sent"]').checked;
      var ok = (!q || tr.dataset.name.indexOf(q) !== -1)
        && (show === 'all' || (show === 'paid' && paid) || (show === 'unpaid' && !paid) || (show === 'notsent' && !sent));
      tr.style.display = ok ? '' : 'none';
    });
  }
  document.getElementById('find').addEventListener('input', filter);
  document.getElementById('show').addEventListener('change', filter);

  var colBtn = document.getElementById('toggle-cols');
  colBtn.addEventListener('click', function () {
    var hidden = document.querySelector('.tb-optional.tb-hidden');
    document.querySelectorAll('.tb-optional').forEach(function (el) { el.classList.toggle('tb-hidden', !hidden); });
    colBtn.textContent = hidden ? colBtn.dataset.hide : colBtn.dataset.show;
  });
  if (!document.querySelector('.tb-optional')) colBtn.classList.add('d-none');

  // ---------------------------------------------------------------- message for parents
  // RM245 for whole ringgit, RM17.50 otherwise.
  function rm(v) {
    v = Math.round((parseFloat(v) || 0) * 100) / 100;
    return 'RM' + (v % 1 === 0 ? String(v) : v.toFixed(2));
  }
  function same(a, b) { return Math.abs(a - b) < 0.005; }

  // The rows billed together: brothers and sisters with the same parent phone.
  function family(tr) {
    return rows.filter(function (r) { return r.dataset.family === tr.dataset.family; });
  }

  // One child's part of the message, e.g. "Tuition RM17.50*14=RM245", "Maths RM165 (12/12 cancel)".
  function childLines(tr) {
    var d = details[tr.dataset.id] || {};
    var lines = [tr.dataset.student], total = 0;
    // Same order as the centre's own bills: Tuition, Bath & Lunch, 1 to 1, then the rest.
    var first = ['tuition', 'food', 'bath', 'lunch', 'tea_break', 'one_to_one'];
    var inputs = Array.prototype.slice.call(tr.querySelectorAll('.tb-amt')).sort(function (a, b) {
      var x = first.indexOf(a.dataset.field), y = first.indexOf(b.dataset.field);
      return (x < 0 ? 99 : x) - (y < 0 ? 99 : y);
    });
    inputs.forEach(function (i) {
      var v = parseFloat(i.dataset.value) || 0, f = i.dataset.field, label = msgLabels[f] || cols[f];
      if (!v) return;
      total += v;
      // Credit: "Credit -RM55 (1-to-1 no make-up -RM55)".
      if (f === 'credit') { lines.push(label + ' -' + rm(-v) + (i.dataset.why ? ' (' + i.dataset.why + ')' : '')); return; }
      var perDay = { tuition: d.daycare, food: d.bath_lunch, bath: d.bath, lunch: d.lunch, tea_break: d.tea_break, transport: d.transport }[f] || null;
      // Single lunches / tea breaks come after the monthly part: "Lunch RM6*2=RM12 (7/12, 8/12)".
      var meals = perDay && perDay.meals && same(v, perDay.amount) ? perDay.meals : [];
      var base = meals.length ? v - perDay.meals_total : v;
      // Days off of an earlier month (fees are paid in advance): "Tuition RM350-RM15.22 (leave Dec 2026 1 days)=RM334.78".
      var daysOff = perDay && (perDay.absent || perDay.credit > 0) && same(v, perDay.amount);
      if (daysOff && base > 0.004) lines.push(label + ' ' + rm(perDay.monthly)
        + (perDay.credits || []).map(function (c) { return '-' + rm(c.amount) + ' (' + @json(__('leave')) + ' ' + c.month + ' ' + c.days + ' ' + @json(__('days')) + ')'; }).join('')
        + '=' + rm(base));
      if (meals.length) {
        if (!daysOff && base > 0.004) lines.push(label + ' ' + rm(base));
        var byPrice = {};
        meals.forEach(function (m) { (byPrice[m.price] = byPrice[m.price] || []).push(m.date); });
        Object.keys(byPrice).forEach(function (p) {
          var n = byPrice[p].length;
          lines.push(label + ' ' + rm(p) + (n > 1 ? '*' + n + '=' + rm(p * n) : '') + ' (' + byPrice[p].join(', ') + ')');
        });
      }
      if (daysOff || meals.length) return;
      // 1-to-1: "BI RM55*5=RM275", then lessons of earlier months with no make-up: "BI 16 Jan 2027 no make-up -RM55".
      var lessons = { one_to_one: d.one_to_one, secondary: d.secondary }[f] || [];
      var off = { one_to_one: d.one_to_one_off, secondary: d.secondary_off }[f] || [];
      var sum = lessons.reduce(function (s, l) { return s + l.amount; }, 0) - off.reduce(function (s, o) { return s + o.amount; }, 0);
      if (lessons.length && same(v, Math.max(0, sum))) {
        lines.push(label);
        lessons.forEach(function (l) {
          lines.push(l.subject + ' ' + (l.lessons ? rm(l.price) + '*' + l.lessons + '=' : '') + rm(l.amount));
        });
        off.forEach(function (o) { lines.push(o.subject + ' ' + o.date + ' ' + @json(__('no make-up')) + ' -' + rm(o.amount)); });
        return;
      }
      lines.push(label + ' ' + rm(v));
    });
    var remarks = tr.querySelector('[data-field="remarks"]').value.trim();
    if (remarks) lines.push(@json(__('Remarks')) + ': ' + remarks);
    lines.push('*TOTAL ' + rm(total) + '*');
    return { lines: lines, total: total };
  }

  function message(tr) {
    var kids = family(tr), lines = ['*' + header + '*', month], all = 0, paid = true;
    kids.forEach(function (r) {
      var c = childLines(r);
      lines.push('');
      lines = lines.concat(c.lines);
      all += c.total;
      if (!r.querySelector('[data-field="paid"]').checked) paid = false;
    });
    if (kids.length > 1) { lines.push(''); lines.push('*' + @json(__('Total for all')) + ' ' + rm(all) + '*'); }
    lines.push('');
    lines.push(paid ? @json(__('Paid. Thank you!')) : @json(__('Thank you!')));
    return lines.join('\n');
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    var t = document.createElement('textarea');
    t.value = text; t.style.position = 'fixed'; t.style.opacity = '0';
    document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove();
    return Promise.resolve();
  }

  var note = document.getElementById('copied'), noteTimer;

  // Receipt PDF with every item on the bill.
  table.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-receipt]');
    if (!btn) return;
    fetch(@json(route('receipt.pdfDetails')), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ account_id: btn.closest('tr').dataset.id, selected_field: Object.keys(cols) })
    }).then(function (r) { if (!r.ok) throw r; return r.json(); })
      .then(function (data) { pdf_generate(data); })
      .catch(function () { alert(@json(__('Could not make the receipt. Please try again.'))); });
  });
  table.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy], [data-wa]');
    if (!btn) return;
    var tr = btn.closest('tr');
    var text = message(tr);
    if (btn.hasAttribute('data-copy')) {
      copyText(text).then(function () {
        note.textContent = @json(__('Message copied. Paste it in WhatsApp.'));
        note.classList.remove('d-none');
        clearTimeout(noteTimer);
        noteTimer = setTimeout(function () { note.classList.add('d-none'); }, 2000);
      });
      return;
    }
    // WhatsApp: open a chat with the parent (or let the admin choose), then tick "Sent".
    window.open('https://wa.me/' + (tr.dataset.phone || '') + '?text=' + encodeURIComponent(text), '_blank', 'noopener');
    family(tr).forEach(function (r) {
      var sent = r.querySelector('[data-field="sent"]');
      if (!sent.checked) { sent.checked = true; save(sent, 'yes'); }
    });
  });

  refreshTotals();
})();
@include('receipt._pdf_script')
</script>
@endpush
