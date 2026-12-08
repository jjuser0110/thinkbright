@extends('layouts.app')

@section('title', __('Monthly Account').' · '.$account_month->month.'/'.$account_month->year)

@php
  // Bill columns: field => [short heading, full name used in tooltips and the parent message].
  $cols = [
    'tuition' => ['Tuition', 'Tuition Fees'],
    'tuition_extra' => ['TT Add', 'Additional Tuition Fees'],
    'one_to_one' => ['1-to-1', '1-to-1 Class'],
    'food' => ['B&L', 'Bath & Lunch'],
    'transport' => ['Trans', 'Transport'],
    'transport_extra' => ['Trans Add', 'Additional Transport'],
    'deposit' => ['Deposit', 'Deposit'],
    'material' => ['Material', 'Material'],
    'registration' => ['Register', 'Registration'],
    'extra' => ['Extra', 'Extra'],
    'extra_2' => ['Extra 2', 'Extra 2'],
  ];
  $accounts = $account_month->accounts;
  // Every column shows. "Hide empty columns" can hide the ones nobody uses this month.
  $used = collect($cols)->keys()->filter(fn ($c) => $accounts->contains(fn ($a) => (float) $a->{$c} != 0))->all();
  $always = ['tuition', 'food', 'transport'];
  $num = fn ($v) => ($v === null || (float) $v == 0.0) ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
  $header = $account_month->branch?->displayName() ?? \App\Models\Branch::DEFAULT_DISPLAY_NAME;
  // Parent phone for WhatsApp: digits only, Malaysian numbers starting with 0 get 60 in front.
  $waPhone = function ($phone) {
      $d = preg_replace('/\D+/', '', (string) $phone);
      if ($d === '') return '';
      return str_starts_with($d, '0') ? '6'.$d : $d;
  };
  // How each amount was worked out (days present, lessons, cancelled dates), for the parent message.
  $details = $accounts->filter(fn ($a) => $a->student)->mapWithKeys(fn ($a) => [
      $a->id => \App\Support\FeeBreakdown::for($a->student, (int) $account_month->year, (int) $account_month->month),
  ]);
  // Brothers and sisters (same parent phone) get one message together.
  $families = $accounts->groupBy(fn ($a) => $waPhone($a->student?->parent_contact) ?: 'row'.$a->id);
  $monthName = \Carbon\Carbon::create((int) $account_month->year, (int) $account_month->month, 1)->format('F Y');
@endphp

@push('styles')
<style>
  .tb-bill-wrap { max-height: 70vh; overflow: auto; }
  .tb-bill { border-collapse: separate; border-spacing: 0; font-size: .8rem; }
  .tb-bill th, .tb-bill td { padding: .3rem .35rem !important; white-space: nowrap; vertical-align: middle; border-bottom: 1px solid var(--bs-border-color, #e9ecef); }
  .tb-bill thead th { position: sticky; top: 0; z-index: 3; background: var(--bs-body-bg, #fff); font-size: .7rem; text-transform: uppercase; }
  .tb-bill tfoot td { position: sticky; bottom: 0; z-index: 3; background: var(--bs-body-bg, #fff); font-weight: 700; border-top: 2px solid var(--bs-border-color, #dee2e6); }
  .tb-bill .tb-stick { position: sticky; left: 0; z-index: 2; background: var(--bs-body-bg, #fff); }
  .tb-bill .tb-stick-2 { left: 2.6rem; min-width: 11rem; box-shadow: 2px 0 0 var(--bs-border-color, #e9ecef); }
  .tb-bill thead .tb-stick, .tb-bill tfoot .tb-stick { z-index: 4; }
  .tb-bill input.tb-amt { width: 4.6rem; text-align: right; border: 1px solid var(--bs-border-color, #d2d6da); border-radius: .375rem; padding: .15rem .3rem; background: transparent; color: inherit; }
  .tb-bill input.tb-amt::-webkit-outer-spin-button, .tb-bill input.tb-amt::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
  .tb-bill input.tb-amt { -moz-appearance: textfield; }
  .tb-bill input.tb-remarks { width: 6rem; transition: width .15s; border: 1px solid var(--bs-border-color, #d2d6da); border-radius: .375rem; padding: .15rem .3rem; background: transparent; color: inherit; }
  .tb-bill input:focus { outline: 2px solid #3b6fd8; outline-offset: 0; }
  .tb-bill input.is-saving { border-color: #f0ad4e; }
  .tb-bill input.is-saved { border-color: #2f9e6e; box-shadow: 0 0 0 2px rgba(47,158,110,.25); }
  .tb-bill input.is-error { border-color: #d9534f; box-shadow: 0 0 0 2px rgba(217,83,79,.3); }
  .tb-bill .tb-total { font-weight: 700; text-align: right; min-width: 4.5rem; }
  .tb-bill input.tb-remarks:focus { width: 14rem; } /* wider while typing */
  /* Sent / Paid tick: a rounded box with a grey border, green with a white tick when checked. */
  .tb-bill input.tb-tick {
    -webkit-appearance: none; appearance: none; width: 20px; height: 20px; margin: 0; cursor: pointer;
    border: 2px solid #b8c2cc; border-radius: 6px; background: #fff center / 12px no-repeat;
    vertical-align: middle; transition: background-color .15s, border-color .15s, box-shadow .15s;
  }
  .tb-bill input.tb-tick:hover { border-color: #2dce89; }
  .tb-bill input.tb-tick:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(45, 206, 137, .3); }
  .tb-bill input.tb-tick:checked {
    border-color: #2dce89; background-color: #2dce89;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='M5 10.5l3.5 3.5L15 7'/%3e%3c/svg%3e");
  }
  .tb-bill input.tb-tick[data-field="sent"]:checked { border-color: #11cdef; background-color: #11cdef; }
  [data-theme="dark"] .tb-bill input.tb-tick:not(:checked) { background-color: transparent; border-color: #6b7a8f; }
  .tb-bill .tb-when { display: block; font-size: .65rem; color: #8392ab; }
  .tb-bill tr.tb-paid > td.tb-stick { background-color: #c8f7c5 !important; }
  [data-theme="dark"] .tb-bill tr.tb-paid > td.tb-stick { background-color: #14532d !important; }
  .tb-bill .tb-act { background: none; border: none; padding: 0 .25rem; color: inherit; }
  .tb-optional.tb-hidden { display: none; }
  .tb-copied { position: fixed; bottom: 1.5rem; left: 50%; transform: translateX(-50%); z-index: 2000; }
</style>
@endpush

@section('body')
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
  <div>
    <h4 class="font-weight-bolder mb-0">{{ __('Account') }} {{ $account_month->month }}/{{ $account_month->year }}</h4>
    @allbranches<p class="text-sm text-secondary mb-0">{{ $account_month->branch?->name }}</p>@endallbranches
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-sm btn-outline-secondary mb-0" id="toggle-cols"
      data-show="{{ __('Show all columns') }}" data-hide="{{ __('Hide empty columns') }}">{{ __('Hide empty columns') }}</button>
    <form method="POST" action="{{ route('account_month.apply_fees', $account_month) }}" data-confirm="{{ __('Refresh all UNPAID rows from current enrolment (daycare, bath & lunch, transport, 1-to-1, classes)? Paid rows are not changed.') }}">
      @csrf
      <button type="submit" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>{{ __('Apply enrolment fees') }}</button>
    </form>
  </div>
</div>

<div class="row g-3 mb-3" id="summary">
  @foreach ([['students', __('Students'), 'fa-users', ''], ['billed', __('Billed'), 'fa-file-invoice', ''], ['paid', __('Paid'), 'fa-check', 'text-success'], ['unpaid', __('Unpaid'), 'fa-hourglass-half', 'text-danger'], ['notsent', __('Not sent yet'), 'fa-paper-plane', 'text-warning']] as [$key, $label, $icon, $color])
    <div class="col-6 col-md">
      <div class="card h-100"><div class="card-body p-3">
        <p class="text-xs mb-1 text-secondary text-uppercase font-weight-bold"><i class="fa-solid {{ $icon }} me-1"></i>{{ $label }}</p>
        <h6 class="mb-0 {{ $color }}" data-sum="{{ $key }}">-</h6>
      </div></div>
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
      <span class="text-xs text-secondary align-self-center">{{ __('Changes save by themselves. Press Enter to go to the next student.') }}</span>
      <a href="{{ route('account_month.view', $account_month) }}" class="btn btn-sm btn-outline-secondary mb-0 ms-auto">{{ __('Read-only view & copy') }}</a>
    </div>

    <div class="tb-bill-wrap">
      <table class="table tb-bill mb-0" id="bill">
        <thead>
          <tr>
            <th class="tb-stick text-center">#</th>
            <th class="tb-stick tb-stick-2">{{ __('Student') }}</th>
            @foreach ($cols as $field => [$short, $full])
              <th class="text-end {{ in_array($field, $always) || in_array($field, $used) ? '' : 'tb-optional' }}" data-col="{{ $field }}" title="{{ $full }}">{{ $short }}</th>
            @endforeach
            <th class="text-end">{{ __('Total') }}</th>
            <th class="text-center">{{ __('Sent') }}</th>
            <th class="text-center">{{ __('Paid') }}</th>
            <th>{{ __('Remarks') }}</th>
            <th class="text-center">{{ __('Copy') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($accounts as $i => $a)
            @php $s = $a->student; @endphp
            <tr id="row-{{ $a->id }}" data-id="{{ $a->id }}" class="{{ $a->paid ? 'tb-paid' : '' }}"
                data-name="{{ mb_strtolower(($s?->name ?? '').' '.($s?->c_name ?? '')) }}"
                data-student="{{ $s?->name }}" data-phone="{{ $waPhone($s?->parent_contact) }}"
                data-family="{{ $waPhone($s?->parent_contact) ?: 'row'.$a->id }}">
              <td class="tb-stick text-center text-secondary">{{ $i + 1 }}</td>
              <td class="tb-stick tb-stick-2">
                @if ($s)<a href="{{ route('student.show', $s) }}" class="text-body font-weight-bold">{{ $s->name }}</a>@if ($s->c_name) <span class="text-secondary">{{ $s->c_name }}</span>@endif
                  @if (($families[$waPhone($s->parent_contact) ?: 'row'.$a->id] ?? collect())->count() > 1)
                    <i class="fa-solid fa-children text-info ms-1" title="{{ __('Has brother or sister here: one message for the family') }}"></i>
                  @endif
                @else - @endif
              </td>
              @foreach ($cols as $field => [$short, $full])
                <td class="text-end {{ in_array($field, $always) || in_array($field, $used) ? '' : 'tb-optional' }}" data-col="{{ $field }}">
                  <input type="number" step="0.01" min="0" inputmode="decimal" class="tb-amt" data-field="{{ $field }}" value="{{ $num($a->{$field}) }}" aria-label="{{ $full }} · {{ $s?->name }}">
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
              </td>
              <td><input type="text" class="tb-remarks" data-field="remarks" value="{{ $a->remarks }}" title="{{ $a->remarks }}" maxlength="255" aria-label="{{ __('Remarks') }} · {{ $s?->name }}"></td>
              <td class="text-center text-nowrap">
                <button type="button" class="tb-act" data-copy title="{{ __('Copy message') }}"><i class="fa-regular fa-copy"></i></button>
              </td>
              <td class="text-center">
                <button type="button" class="tb-act text-danger" title="{{ __('Delete') }}" onclick="if (confirm(@js(__('Remove this student from this month?')))) { window.location.href = @js(route('account_month.destroy_specific_acc', $a)); }"><i class="fas fa-trash-alt"></i></button>
              </td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr>
            <td class="tb-stick"></td>
            <td class="tb-stick tb-stick-2">{{ __('Total') }}</td>
            @foreach ($cols as $field => $x)
              <td class="text-end {{ in_array($field, $always) || in_array($field, $used) ? '' : 'tb-optional' }}" data-col="{{ $field }}" data-foot="{{ $field }}"></td>
            @endforeach
            <td class="text-end" data-foot="total"></td>
            <td colspan="5"></td>
          </tr>
        </tfoot>
      </table>
    </div>
    @if ($accounts->isEmpty())
      <p class="text-sm text-secondary mt-3 mb-0">{{ __('No students in this month yet.') }}</p>
    @endif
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
  var msgLabels = { tuition: 'Tuition', food: 'Bath & Lunch', one_to_one: '1 to 1 Tuition', tuition_extra: 'Holiday class' };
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
      tr.querySelectorAll('input.tb-amt').forEach(function (i) { var v = parseFloat(i.value) || 0; sums[i.dataset.field] += v; total += v; });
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
    if (i.type === 'checkbox') save(i, i.checked ? 'yes' : 'no');
    else save(i, i.value.trim());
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
    var first = ['tuition', 'food', 'one_to_one'];
    var inputs = Array.prototype.slice.call(tr.querySelectorAll('input.tb-amt')).sort(function (a, b) {
      var x = first.indexOf(a.dataset.field), y = first.indexOf(b.dataset.field);
      return (x < 0 ? 99 : x) - (y < 0 ? 99 : y);
    });
    inputs.forEach(function (i) {
      var v = parseFloat(i.value) || 0, f = i.dataset.field, label = msgLabels[f] || cols[f];
      if (!v) return;
      total += v;
      var perDay = f === 'tuition' ? d.daycare : (f === 'food' ? d.bath_lunch : null);
      if (perDay && perDay.days !== null && same(v, perDay.daily * perDay.days)) {
        lines.push(label + ' ' + rm(perDay.daily) + '*' + perDay.days + '=' + rm(v));
        return;
      }
      var lessons = f === 'one_to_one' ? (d.one_to_one || []) : [];
      var sum = lessons.reduce(function (s, l) { return s + l.amount; }, 0);
      if (lessons.length && same(v, sum)) {
        lines.push(label);
        lessons.forEach(function (l) {
          lines.push(l.subject + ' ' + rm(l.amount) + (l.cancelled.length ? ' (' + l.cancelled.join(', ') + ' cancel)' : ''));
        });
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
  table.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy], [data-wa]');
    if (!btn) return;
    var tr = btn.closest('tr');
    var text = message(tr);
    if (btn.hasAttribute('data-copy')) {
      copyText(text).then(function () {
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
</script>
@endpush
