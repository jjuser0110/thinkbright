@extends('layouts.app')

@section('title', __('Reports'))

@php
  $rm = fn ($v) => number_format((float) $v, 2);
  $ymLabel = fn ($y, $m) => \Carbon\Carbon::create((int) $y, (int) $m, 1)->format('M Y');
@endphp

@push('styles')
<style>
  .tb-rep td, .tb-rep th { padding: .45rem .6rem !important; font-size: .8rem !important; white-space: nowrap; }
  .tb-rep .num { text-align: right; font-variant-numeric: tabular-nums; }
  .tb-rep tfoot td, .tb-rep tfoot th { font-weight: 700; border-top: 2px solid #dee2e6; }
  .tb-rep thead th { font-size: .65rem !important; text-transform: uppercase; color: #8392ab; font-weight: 700; }
  .tb-types .nav-link { font-size: .8rem; padding: .4rem .9rem; color: #67748e; border-radius: .5rem; }
  .tb-types .nav-link.active { background: linear-gradient(310deg, #7928ca, #ff0080) !important; color: #fff !important; box-shadow: 0 2px 6px rgba(0,0,0,.12); }
  .tb-pl { width: 100%; }
  .tb-pl td, .tb-pl th { vertical-align: middle; }
  .tb-pl td.num, .tb-pl th.num { width: 130px; }
  .tb-pl td:last-child, .tb-pl th:last-child { width: 150px; }
  .tb-pl td, .tb-pl th { border-bottom: 1px solid #f0f2f5; }
  .tb-pl .tb-pl-head td { font-weight: 700; text-transform: uppercase; font-size: .7rem !important; letter-spacing: .03em; padding-top: .6rem !important; padding-bottom: .6rem !important; }
  .tb-pl .tb-pl-head.in td { background: #eaf7f0; color: #1f7a52; }
  .tb-pl .tb-pl-head.out td { background: #fdeeee; color: #b4322e; }
  .tb-pl .tb-pl-in td:first-child, .tb-pl .tb-pl-out td:first-child { padding-left: 1.6rem !important; }
  .tb-pl .tb-pl-sum-in td, .tb-pl .tb-pl-sum-out td { font-weight: 700; border-top: 1px solid #adb5bd; background: #f8f9fa; }
  .tb-pl .tb-pl-net td { font-weight: 800; font-size: .95rem !important; padding-top: .8rem !important; padding-bottom: .8rem !important; border-top: 2px solid #344767; }
  .tb-pl .tb-pl-net.good td { background: #eaf7f0; } .tb-pl .tb-pl-net.bad td { background: #fdeeee; }
  .tb-pl .tb-pl-gap td { border: 0; padding: .4rem !important; }
  .tb-pl .tb-pl-owe td, .tb-pl .tb-pl-owe2 td { color: #b26b00; background: #fff8e6; }
  .tb-pl .tb-share { display: inline-block; width: 60px; height: 6px; background: #eef0f3; border-radius: 3px; vertical-align: middle; margin-right: .4rem; overflow: hidden; }
  .tb-pl .tb-share i { display: block; height: 100%; border-radius: 3px; }
  .tb-pl a { color: inherit; border-bottom: 1px dotted #8392ab; }
  @media print { .sidenav, .navbar-main, .d-print-none { display: none !important; } .main-content { margin-left: 0 !important; } }
</style>
@endpush

@section('body')
<x-page-header :title="__('Reports')" />
@php
  $branchName = $branchId ? $branches->firstWhere('id', $branchId)?->name : ($canChoose ? __('All branches') : \App\Support\BranchContext::current()?->name);
  $period = $from === $to ? \Carbon\Carbon::createFromFormat('Y-m', $from)->format('M Y') : \Carbon\Carbon::createFromFormat('Y-m', $from)->format('M Y').' – '.\Carbon\Carbon::createFromFormat('Y-m', $to)->format('M Y');
@endphp
<ul class="nav nav-pills tb-types bg-white border-radius-lg p-1 mb-3 d-print-none shadow-sm">
  @foreach (\App\Http\Controllers\ReportController::typesFor(auth()->user()) as $key => $label)
    <li class="nav-item"><a href="{{ request()->fullUrlWithQuery(['type' => $key]) }}" class="nav-link {{ $type === $key ? 'active' : '' }}">{{ __($label) }}</a></li>
  @endforeach
</ul>
<div class="card mb-4 d-print-none">
  <div class="card-body py-3">
    <form method="GET" action="{{ route('report.index') }}" class="row g-2 align-items-end">
      <input type="hidden" name="type" value="{{ $type }}">
      <div class="col-6 col-md-2"><label class="form-label" for="from">{{ __('From month') }}</label><input type="month" class="form-control form-control-sm" id="from" name="from" value="{{ $from }}"></div>
      <div class="col-6 col-md-2"><label class="form-label" for="to">{{ __('To month') }}</label><input type="month" class="form-control form-control-sm" id="to" name="to" value="{{ $to }}"></div>
      @if ($type === 'expenses')
        <div class="col-md-2"><label class="form-label" for="category">{{ __('Category') }}</label>
          <select class="form-select" id="category" name="category">
            <option value="">{{ __('All') }}</option>
            @foreach (['salary' => 'Teacher salaries'] + \App\Models\Payment::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ __($l) }}</option>@endforeach
          </select>
        </div>
      @endif
      @if (in_array($type, ['billing', 'payroll'], true))
        <div class="col-md-2"><label class="form-label" for="status">{{ __('Status') }}</label>
          <select class="form-select" id="status" name="status">
            <option value="">{{ __('All') }}</option>
            <option value="paid" @selected(($filters['status'] ?? '') === 'paid')>{{ __('Paid') }}</option>
            <option value="unpaid" @selected(($filters['status'] ?? '') === 'unpaid')>{{ __('Unpaid') }}</option>
          </select>
        </div>
      @endif
      @if ($type === 'receipts')
        <div class="col-md-2"><label class="form-label" for="into">{{ __('Paid into') }}</label>
          <select class="form-select" id="into" name="into">
            <option value="">{{ __('All') }}</option>
            @foreach ($bankAccounts as $b)<option value="{{ $b->id }}" @selected(($filters['into'] ?? '') === (string) $b->id)>{{ trim(($b->bank?->name ?? '').' '.$b->account_name) }}</option>@endforeach
            <option value="cash" @selected(($filters['into'] ?? '') === 'cash')>{{ __('Cash') }}</option>
          </select>
        </div>
      @endif
      @if (in_array($type, ['billing', 'receipts'], true))
        <div class="col-md-2"><label class="form-label" for="q">{{ __('Student') }}</label><input type="search" class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
      @endif
      <div class="col-auto"><button class="btn btn-sm bg-gradient-primary mb-0">{{ __('Show') }}</button></div>
      <div class="col d-flex flex-wrap gap-2 justify-content-md-end">
        <a class="btn btn-sm btn-outline-secondary mb-0" href="{{ request()->fullUrlWithQuery(['from' => now()->format('Y-m'), 'to' => now()->format('Y-m')]) }}">{{ __('This month') }}</a>
        <a class="btn btn-sm btn-outline-secondary mb-0" href="{{ request()->fullUrlWithQuery(['from' => now()->subMonthsNoOverflow(11)->format('Y-m'), 'to' => now()->format('Y-m')]) }}">{{ __('Last 12 months') }}</a>
        <button type="button" class="btn btn-sm btn-outline-secondary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
      </div>
    </form>
  </div>
</div>

<h6 class="tb-card-title mb-3">{{ $branchName }} <span class="text-secondary text-sm font-weight-normal">· {{ $period }}</span></h6>
@if ($type === 'summary')
  <div class="row g-3 mb-4">
    @foreach ([
      [__('Money in'), $total['income'], 'fa-money-bill-wave', 'text-success'],
      [__('Money out'), $total['costs'], 'fa-receipt', 'text-danger'],
      [__('Net profit'), $total['net'], 'fa-scale-balanced', $total['net'] >= 0 ? 'text-success' : 'text-danger'],
      [__('Fees not collected yet'), $total['unpaid'], 'fa-file-invoice-dollar', 'text-warning'],
    ] as [$label, $value, $icon, $color])
      <div class="col-6 col-xl-3">
        <div class="card h-100"><div class="card-body p-3">
          <p class="tb-stat-label mb-1"><i class="fa-solid {{ $icon }} me-1"></i>{{ $label }}</p>
          <h5 class="font-weight-bolder mb-0 {{ $color }}">RM {{ $rm($value) }}</h5>
        </div></div>
      </div>
    @endforeach
  </div>
@endif
<div class="card mb-4">
  <div class="card-header pb-0"><h6 class="tb-card-title">{{ __(\App\Http\Controllers\ReportController::TYPES[$type]) }}</h6></div>
  <div class="card-body">
    <div class="table-responsive">
    @switch($type)
      @case('summary')
        @php
          $cols = $months->keys()->all();
          $cur = end($cols); $prev = $single ? $cols[0] : null;
          $lbl = fn ($ym) => \Carbon\Carbon::create(intdiv($ym, 100), $ym % 100, 1)->format('M Y');
          // A number links to the list behind it, for that month (or the whole range for the total).
          $go = function ($type, $ym = null, $extra = []) use ($from, $to) {
              $m = $ym ? sprintf('%04d-%02d', intdiv($ym, 100), $ym % 100) : null;
              return request()->fullUrlWithQuery(['type' => $type, 'from' => $m ?? $from, 'to' => $m ?? $to] + $extra);
          };
          $catSum = fn ($cat, $ym = null) => $ym ? ($cats[$cat][$ym] ?? 0) : array_sum(array_filter($cats[$cat] ?? [], fn ($v, $k) => $k >= (int) str_replace('-', '', $from), ARRAY_FILTER_USE_BOTH));
          $canPayroll = auth()->user()->isSuperadmin();   // admins see the salary totals, not the per-person list
          $catLink = ['lunch' => ['lunch', []], 'transport' => ['transport', []]];
          $lines = [
            ['in', __('Fees collected'), __('Monthly Account bills marked paid'), fn ($ym) => $ym ? $months[$ym]['collected'] : $total['collected'], fn ($ym) => $go('billing', $ym, ['status' => 'paid'])],
            ['in', __('Other income'), __('Other Income entries'), fn ($ym) => $ym ? $months[$ym]['extra'] : $total['extra'], fn ($ym) => $go('income', $ym)],
            ['sum-in', __('Total income'), '', fn ($ym) => $ym ? $months[$ym]['income'] : $total['income'], null],
            ['out', __('Salaries'), __('Salaries marked paid, employer cost incl. EPF / SOCSO / SIP'), fn ($ym) => $ym ? $months[$ym]['salary'] : $total['salary'], ($canPayroll ? fn ($ym) => $go('payroll', $ym, ['status' => 'paid']) : null)],
          ];
          $catTotal = fn ($cat) => $single ? (float) $catSum($cat, $cur) : (float) $catSum($cat);
          uksort($cats, fn ($a, $b) => $catTotal($b) <=> $catTotal($a));
          foreach ($cats as $cat => $x) {
            if (! $catTotal($cat) && ! ($single && $catSum($cat, $prev))) continue;   // nothing spent: no line
            [$t, $q] = $catLink[$cat] ?? ['expenses', ['category' => $cat]];
            $lines[] = ['out', __(\App\Models\Payment::CATEGORIES[$cat] ?? \App\Models\Payment::OLD_CATEGORIES[$cat] ?? ucfirst($cat)), __('Expenses entries'), fn ($ym) => $catSum($cat, $ym), fn ($ym) => $go($t, $ym, $q)];
          }
          $lines[] = ['sum-out', __('Total expenses'), '', fn ($ym) => $ym ? $months[$ym]['costs'] : $total['costs'], null];
          $lines[] = ['net', __('Net profit'), __('Total income − total expenses'), fn ($ym) => $ym ? $months[$ym]['net'] : $total['net'], null];
          $lines[] = ['owe', __('Fees not collected yet'), __('Bills not marked paid'), fn ($ym) => $ym ? $months[$ym]['unpaid'] : $total['unpaid'], fn ($ym) => $go('billing', $ym, ['status' => 'unpaid'])];
          $lines[] = ['owe2', __('Salaries not paid yet'), __('On the payroll sheet but not marked paid: not in money out'), fn ($ym) => $ym ? $months[$ym]['salary_unpaid'] : $total['salary_unpaid'], ($canPayroll ? fn ($ym) => $go('payroll', $ym, ['status' => 'unpaid']) : null)];
          $show = $single ? [$cur, $prev] : $cols;
          $base = fn ($kind) => (float) ($single ? $months[$cur][$kind === 'in' ? 'income' : 'costs'] : $total[$kind === 'in' ? 'income' : 'costs']);
          $span = count($show) + 3;
        @endphp
        <p class="text-xs text-secondary mb-2 d-print-none">{{ __('Click a number to see the entries behind it.') }}</p>
        <table class="table tb-rep tb-pl mb-0">
          <thead><tr><th></th>
            @foreach ($show as $ym)<th class="num">{{ $lbl($ym) }}@if ($single && $ym === $prev)<span class="d-block fw-normal text-xxs">{{ __('last month') }}</span>@endif</th>@endforeach
            @if ($single)<th class="num">{{ __('Change') }}</th>@else<th class="num">{{ __('Total') }}</th>@endif
            <th class="num">{{ __('Share') }}</th>
          </tr></thead>
          <tbody>
            @foreach ($lines as [$kind, $label, $note, $val, $link])
              @if ($kind === 'in' && $loop->first)<tr class="tb-pl-head in"><td colspan="{{ $span }}"><i class="fa-solid fa-arrow-down me-1"></i>{{ __('Money in') }}</td></tr>@endif
              @if ($kind === 'out' && ($lines[$loop->index - 1][0] ?? '') === 'sum-in')<tr class="tb-pl-head out"><td colspan="{{ $span }}"><i class="fa-solid fa-arrow-up me-1"></i>{{ __('Money out') }}</td></tr>@endif
              @if ($kind === 'owe')<tr class="tb-pl-gap"><td colspan="{{ $span }}"></td></tr>@endif
              @php $main = (float) ($single ? $val($cur) : $val(null)); @endphp
              <tr class="tb-pl-{{ $kind }} {{ $kind === 'net' ? ($main < 0 ? 'bad' : 'good') : '' }}">
                <td>@if (in_array($kind, ['owe', 'owe2'], true))<i class="fa-solid fa-triangle-exclamation me-1"></i>@endif{{ $label }}@if ($note) <i class="fa-regular fa-circle-question text-secondary text-xs d-print-none" title="{{ $note }}"></i>@endif</td>
                @foreach ($show as $ym)
                  @php $v = (float) $val($ym); @endphp
                  <td class="num {{ $single && $ym === $prev ? 'text-secondary' : '' }} {{ $kind === 'net' ? ($v < 0 ? 'text-danger' : 'text-success') : '' }}">@if ($link && $v)<a href="{{ $link($ym) }}">{{ $rm($v) }}</a>@else{{ $v ? $rm($v) : '-' }}@endif</td>
                @endforeach
                @if ($single)
                  @php $p = (float) $val($prev); $d = $main - $p; $good = in_array($kind, ['in', 'sum-in', 'net']) ? $d >= 0 : $d <= 0; @endphp
                  <td class="num {{ $d == 0 ? 'text-secondary' : ($good ? 'text-success' : 'text-danger') }}">
                    @if ($d == 0)–@else<i class="fa-solid fa-caret-{{ $d > 0 ? 'up' : 'down' }} me-1"></i>{{ $rm(abs($d)) }}@if ($p)<span class="text-xxs ms-1">({{ round(abs($d) / abs($p) * 100) }}%)</span>@endif @endif
                  </td>
                @else
                  <td class="num fw-bold {{ $kind === 'net' ? ($main < 0 ? 'text-danger' : 'text-success') : '' }}">@if ($link && $main)<a href="{{ $link(null) }}">{{ $rm($main) }}</a>@else{{ $rm($main) }}@endif</td>
                @endif
                <td class="num text-nowrap">
                  @if (in_array($kind, ['in', 'out'], true) && ($b = $base($kind)) > 0)
                    @php $pct = round($main / $b * 100); @endphp
                    <span class="tb-share"><i style="width: {{ min(100, max(0, $pct)) }}%; background: {{ $kind === 'in' ? '#2f9e6e' : '#d9534f' }}"></i></span><span class="text-xs">{{ $pct }}%</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>

        @break

      @case('billing')
        <p class="text-xs mb-2">@foreach ($months as $mo)<a href="{{ route('account_month.edit', $mo) }}" class="me-2">{{ __('Monthly account') }} {{ $ymLabel($mo->year, $mo->month) }}</a>@endforeach</p>
        <table class="table table-striped align-middle tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Student') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Paid on') }}</th></tr></thead>
          <tbody>
            @foreach ($accounts as $a)
              <tr><td>{{ $a->month ? $ymLabel($a->month->year, $a->month->month) : '' }}</td><td>{{ $a->student?->name }}</td><td class="num">{{ $rm($a->total) }}</td>
                <td>@if ($a->paid)<span class="text-success">{{ __('Paid') }}</span>@else<span class="text-danger">{{ __('Unpaid') }}</span>@endif</td><td>{{ $a->paid ? \Carbon\Carbon::parse($a->paid)->format('d/m/Y') : '' }}</td></tr>
            @endforeach
          </tbody>
          <tfoot><tr><td colspan="2">{{ __('Total') }} ({{ $accounts->count() }})</td><td class="num">{{ $rm($accounts->sum('total')) }}</td><td colspan="2">{{ __('Paid') }} {{ $rm($accounts->whereNotNull('paid')->sum('total')) }} · {{ __('Outstanding') }} {{ $rm($accounts->whereNull('paid')->sum('total')) }}</td></tr></tfoot>
        </table>
        @break

      @case('income')
        <table class="table table-striped align-middle tb-rep mb-3 w-auto">
          <thead><tr><th>{{ __('Month') }}</th><th class="num">{{ __('Fees collected') }}</th><th class="num">{{ __('Extra income') }}</th><th class="num">{{ __('Total') }}</th></tr></thead>
          <tbody>@foreach ($months as $ymKey => $m)<tr><td>{{ \App\Support\BranchPerformance::label($ymKey) }}</td><td class="num">{{ $rm($m['collected']) }}</td><td class="num">{{ $rm($m['extra']) }}</td><td class="num">{{ $rm($m['income']) }}</td></tr>@endforeach</tbody>
        </table>
        <h6>{{ __('Extra earnings') }}</h6>
        <table class="table table-striped align-middle tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Title') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
          <tbody>@forelse ($extra as $e)<tr><td>{{ $ymLabel($e->year, $e->month) }}</td><td>{{ $e->title }}</td><td>{{ \Illuminate\Support\Str::limit($e->description, 60) }}</td><td class="num">{{ $rm($e->amount) }}</td></tr>@empty<tr><td colspan="4" class="text-secondary">{{ __('No extra earnings.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td colspan="3">{{ __('Total') }}</td><td class="num">{{ $rm($extra->sum('amount')) }}</td></tr></tfoot>
        </table>
        @break

      @case('expenses')
        <table class="table table-striped align-middle tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Category') }}</th><th>{{ __('Title') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
          <tbody>
            @foreach ($payments as $p)<tr><td>{{ $ymLabel($p->year, $p->month) }}</td><td>{{ $p->categoryLabel() }}</td><td>{{ $p->shownTitle() }}</td><td class="num">{{ $rm($p->amount) }}</td></tr>@endforeach
            @foreach ($food as $fd)<tr><td>{{ $ymLabel($fd->year, $fd->month) }}</td><td>{{ __('Food purchase') }}</td><td>{{ $fd->item }}</td><td class="num">{{ $rm($fd->total) }}</td></tr>@endforeach
          </tbody>
          <tfoot><tr><td colspan="3">{{ __('Total') }}</td><td class="num">{{ $rm($payments->sum('amount') + $food->sum('total')) }}</td></tr></tfoot>
        </table>
        @break

      @case('lunch')
        <table class="table table-striped align-middle tb-rep mb-0 w-auto">
          <thead><tr><th>{{ __('Date') }}</th><th class="num">{{ __('Students') }}</th><th class="num">{{ __('Teachers') }}</th><th class="num">{{ __('Extra') }}</th><th class="num">{{ __('Sets') }}</th><th class="num">{{ __('Cost') }}</th></tr></thead>
          <tbody>@forelse ($days as $d)<tr><td><a href="{{ route('lunch.index', ['date' => $d->date->toDateString()]) }}">{{ $d->date->format('D d/m/Y') }}</a></td><td class="num">{{ count($d->student_ids) }}</td><td class="num">{{ count($d->teacher_ids) }}</td><td class="num">{{ $d->extra_sets }}</td><td class="num">{{ $d->sets() }}</td><td class="num">{{ $rm($d->total) }}</td></tr>@empty<tr><td colspan="6" class="text-secondary">{{ __('No lunch saved.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td>{{ __('Total') }}</td><td class="num">{{ $days->sum(fn ($d) => count($d->student_ids)) }}</td><td class="num">{{ $days->sum(fn ($d) => count($d->teacher_ids)) }}</td><td class="num">{{ $days->sum('extra_sets') }}</td><td class="num">{{ $days->sum(fn ($d) => $d->sets()) }}</td><td class="num">{{ $rm($days->sum('total')) }}</td></tr></tfoot>
        </table>
        @break

      @case('transport')
        <table class="table table-striped align-middle tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Category') }}</th><th>{{ __('Title') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
          <tbody>@forelse ($payments as $p)<tr><td>{{ $ymLabel($p->year, $p->month) }}</td><td>{{ $p->categoryLabel() }}</td><td>{{ $p->shownTitle() }}</td><td class="num">{{ $rm($p->amount) }}</td></tr>@empty<tr><td colspan="4" class="text-secondary">{{ __('No transport expenses.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td colspan="3">{{ __('Total') }}</td><td class="num">{{ $rm($payments->sum('amount')) }}</td></tr></tfoot>
        </table>
        @break

      @case('receipts')
        <table class="table table-striped align-middle tb-rep mb-0">
          <thead><tr><th>{{ __('Receipt no.') }}</th><th>{{ __('Date paid') }}</th><th>{{ __('Student') }}</th><th>{{ __('Bill month') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Paid into') }}</th><th>{{ __('Reference') }}</th><th class="text-center">{{ __('Receipt') }}</th></tr></thead>
          <tbody>
            @forelse ($accounts as $a)
              <tr>
                <td>{{ $a->receipt_no ?? '—' }}</td>
                <td>{{ \Carbon\Carbon::parse($a->paid)->format('d/m/Y') }}</td>
                <td>{{ $a->student?->name }}</td>
                <td>@if ($a->month)<a href="{{ route('account_month.edit', $a->account_month_id) }}#row-{{ $a->id }}">{{ $ymLabel($a->month->year, $a->month->month) }}</a>@endif</td>
                <td class="num">{{ $rm($a->total) }}</td>
                <td>{{ $a->paidIntoLabel() ?? __('Not recorded') }}</td>
                <td>{{ $a->paid_ref }}</td>
                <td class="text-center"><x-actions><button type="button" class="tb-act text-primary" data-receipt="{{ $a->id }}" title="{{ __('Receipt') }}" aria-label="{{ __('Receipt') }}"><i class="fa-solid fa-file-arrow-down"></i></button></x-actions></td>
              </tr>
            @empty
              <tr><td colspan="8" class="text-secondary">{{ __('No payments received.') }}</td></tr>
            @endforelse
          </tbody>
          <tfoot>
            <tr><td colspan="4">{{ __('Total') }} ({{ $accounts->count() }})</td><td class="num">{{ $rm($accounts->sum('total')) }}</td>
              <td colspan="3" class="text-xs">@foreach ($accounts->groupBy(fn ($a) => $a->paidInto ? trim(($a->paidInto->bank?->name ?? '').' '.$a->paidInto->account_name) : __('Cash / not recorded')) as $where => $list){{ $where }} {{ $rm($list->sum('total')) }}@if (! $loop->last) · @endif @endforeach</td></tr>
          </tfoot>
        </table>
        @push('scripts')
        <script>
          document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-receipt]');
            if (!b) return;
            fetch(@json(route('receipt.pdfDetails')), {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
              body: JSON.stringify({ account_id: b.dataset.receipt, selected_field: @json(array_keys(\App\Http\Controllers\ReceiptController::ITEMS)) })
            }).then(function (r) { return r.json(); }).then(function (d) { pdf_generate(d); });
          });
          @include('receipt._pdf_script')
        </script>
        @endpush
        @break

      @case('payroll')
        <table class="table table-striped align-middle tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Staff') }}</th><th class="num">{{ __('Basic') }}</th><th class="num">{{ __('Teaching commission') }}</th><th class="num">{{ __('Handling commission') }}</th><th class="num">{{ __('Gross') }}</th><th class="num">{{ __('Net pay') }}</th><th class="num">{{ __('Employer total') }}</th><th>{{ __('Status') }}</th></tr></thead>
          <tbody>@forelse ($salaries as $s)<tr><td>{{ $s->year_month }}</td><td>{{ $s->user?->name }}</td><td class="num">{{ $rm($s->basic) }}</td><td class="num">{{ $rm($s->commission) }}</td><td class="num">{{ $rm($s->handling_commission) }}</td><td class="num">{{ $rm($s->gross_pay) }}</td><td class="num">{{ $rm($s->net_pay) }}</td><td class="num">{{ $rm($s->employer_total_paid) }}</td>
            <td><a href="{{ route('salary.pay', $s) }}">@if ($s->paid_at)<span class="text-success">{{ __('Paid') }}</span>@else<span class="text-danger">{{ __('Not paid') }}</span>@endif</a></td></tr>@empty<tr><td colspan="8" class="text-secondary">{{ __('No salaries.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td colspan="2">{{ __('Total') }}</td><td class="num">{{ $rm($salaries->sum('basic')) }}</td><td class="num">{{ $rm($salaries->sum('commission')) }}</td><td class="num">{{ $rm($salaries->sum('handling_commission')) }}</td><td class="num">{{ $rm($salaries->sum('gross_pay')) }}</td><td class="num">{{ $rm($salaries->sum('net_pay')) }}</td><td class="num">{{ $rm($salaries->sum('employer_total_paid')) }}</td><td></td></tr></tfoot>
        </table>
        @break
    @endswitch
    </div>
  </div>
</div>
@if ($type === 'summary' && $byBranch->isNotEmpty())
  <div class="card mb-4">
    <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Compare branches') }} <span class="text-sm text-secondary font-weight-normal">· {{ $period }}</span></h6></div>
    <div class="card-body table-responsive">
      <table class="table table-striped align-middle tb-rep mb-0">
        <thead><tr><th>{{ __('Branch') }}</th><th class="num">{{ __('Money in') }}</th><th class="num">{{ __('Money out') }}</th><th class="num">{{ __('Net profit') }}</th><th class="num">{{ __('Fees not collected yet') }}</th></tr></thead>
        <tbody>
          @foreach ($byBranch as $bid => $b)
            <tr><td><a href="{{ request()->fullUrlWithQuery(['branch' => $bid]) }}">{{ $branches->firstWhere('id', $bid)?->name }}</a></td><td class="num">{{ $rm($b['income']) }}</td><td class="num">{{ $rm($b['costs']) }}</td><td class="num font-weight-bold {{ $b['net'] < 0 ? 'text-danger' : 'text-success' }}">{{ $rm($b['net']) }}</td><td class="num">{{ $rm($b['unpaid']) }}</td></tr>
          @endforeach
        </tbody>
        <tfoot><tr><td>{{ __('All branches') }}</td><td class="num">{{ $rm($byBranch->sum('income')) }}</td><td class="num">{{ $rm($byBranch->sum('costs')) }}</td><td class="num {{ $byBranch->sum('net') < 0 ? 'text-danger' : 'text-success' }}">{{ $rm($byBranch->sum('net')) }}</td><td class="num">{{ $rm($byBranch->sum('unpaid')) }}</td></tr></tfoot>
      </table>
    </div>
  </div>
@endif
@endsection
