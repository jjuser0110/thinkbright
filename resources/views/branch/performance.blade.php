@extends('layouts.app')

@section('title', __('Branch Performance'))

@php
  $rm = fn ($v) => number_format($v, 2);
  $cards = [
    [__('Fees collected'), $summary['collected'], 'fa-money-bill-wave', 'text-success'],
    [__('Other income'), $summary['extra'], 'fa-hand-holding-dollar', 'text-success'],
    [__('Costs'), $summary['costs'], 'fa-receipt', 'text-danger'],
    [__('Net'), $summary['net'], 'fa-scale-balanced', $summary['net'] >= 0 ? 'text-success' : 'text-danger'],
    [__('Unpaid bills'), $summary['unpaid'], 'fa-file-invoice-dollar', 'text-warning'],
  ];
  $chart = $months->map(fn ($m, $ym) => ['label' => \App\Support\BranchPerformance::label($ym), 'income' => $m['income'], 'costs' => $m['costs'], 'net' => $m['net']])->values();
@endphp

@push('styles')
<style>
  .tb-perf td,   .tb-perf th { padding: .45rem .45rem !important; font-size: .8rem !important; white-space: nowrap; }
  .tb-perf tfoot td { font-weight: 700; border-top: 2px solid var(--bs-border-color, #dee2e6); }
</style>
@endpush

@section('body')
<x-page-header :subtitle="__('Compare branch income, costs and salaries month by month.')" :title="__('Branch Performance')" />
<div class="card mb-4">
  <div class="card-body py-3">
    <form method="GET" action="{{ route('branch.performance') }}" class="row g-3 align-items-end">
      @if ($canChoose)
        <div class="col-md-3">
          <label class="form-label" for="branch">{{ __('Branch') }}</label>
          <select class="form-select" id="branch" name="branch">
            <option value="0">{{ __('All branches') }}</option>
            @foreach ($branches as $b)
              <option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>
            @endforeach
          </select>
        </div>
      @endif
      <div class="col-md-3">
        <label class="form-label" for="from">{{ __('From month') }}</label>
        <input type="month" class="form-control" id="from" name="from" value="{{ $from }}">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="to">{{ __('To month') }}</label>
        <input type="month" class="form-control" id="to" name="to" value="{{ $to }}">
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn bg-gradient-primary mb-0 w-100">{{ __('Show') }}</button>
      </div>
    </form>
  </div>
</div>

<h6 class="tb-card-title mb-1">{{ $branchName }} <span class="text-secondary text-sm font-weight-normal">· {{ \App\Support\BranchPerformance::label((int) str_replace('-', '', $from)) }} – {{ \App\Support\BranchPerformance::label((int) str_replace('-', '', $to)) }}</span></h6>
<p class="text-xs text-secondary mb-3"><i class="fa-regular fa-circle-question me-1"></i>{{ __('By bill month: fees collected are the bills of these months that are paid, whenever they were paid. For money by the day it came in, see Reports > Receipts.') }}</p>

<div class="tb-stats">
  @foreach ($cards as [$label, $value, $icon, $color])
    <div class="tb-stat"><div class="tb-stat-head"><span class="tb-stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span><span class="tb-stat-label">{{ $label }}</span></div>
      <div class="tb-stat-value {{ $color }}">RM {{ $rm($value) }}</div>
    </div>
  @endforeach
  <div class="tb-stat"><div class="tb-stat-head"><span class="tb-stat-icon" aria-hidden="true"><i class="fa-solid fa-users"></i></span><span class="tb-stat-label">{{ __('People now') }}</span></div>
    <div class="tb-stat-value">{{ $chosenHeads['students'] }} <span class="text-sm fw-normal">{{ __('students') }}</span></div>
    <div class="tb-stat-sub">{{ $chosenHeads['teachers'] }} {{ __('teachers') }}</div>
  </div>
</div>

@if ($canChoose && $branches->count() > 1)
  <div class="card mb-4">
    <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Compare branches') }}</h6></div>
    <div class="card-body table-responsive">
      <table class="table table-striped align-middle tb-perf mb-0">
        <thead>
          <tr>
            <th>{{ __('Branch') }}</th>
            <th class="text-center">{{ __('Teachers') }}</th>
            <th class="text-end">{{ __('Billed') }}</th>
            <th class="text-end">{{ __('Fees collected') }}</th>
            <th class="text-end">{{ __('Unpaid') }}</th>
            <th class="text-end">{{ __('Other income') }}</th>
            <th class="text-end">{{ __('Lunch') }}</th>
            <th class="text-end">{{ __('Transport') }}</th>
            <th class="text-end">{{ __('Other expenses') }}</th>
            <th class="text-end">{{ __('Salary') }}</th>
            <th class="text-end">{{ __('Net') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($branches as $b)
            @php $p = $perBranch[$b->id]; @endphp
            <tr @class(['table-active' => $branchId == $b->id])>
              <td><a href="{{ route('branch.performance', ['branch' => $b->id, 'from' => $from, 'to' => $to]) }}">{{ $b->name }}</a></td>
              <td class="text-center">{{ $heads[$b->id]['teachers'] }}</td>
              <td class="text-end">{{ $rm($p['billed']) }}</td>
              <td class="text-end">{{ $rm($p['collected']) }}</td>
              <td class="text-end">{{ $rm($p['unpaid']) }}</td>
              <td class="text-end">{{ $rm($p['extra']) }}</td>
              <td class="text-end">{{ $rm($p['lunch']) }}</td>
              <td class="text-end">{{ $rm($p['transport']) }}</td>
              <td class="text-end">{{ $rm($p['other_costs']) }}</td>
              <td class="text-end">{{ $rm($p['salary']) }}</td>
              <td class="text-end font-weight-bold {{ $p['net'] >= 0 ? 'text-success' : 'text-danger' }}">{{ $rm($p['net']) }}</td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr>
            <td>{{ __('All branches') }}</td>
            <td class="text-center">{{ collect($heads)->sum('teachers') }}</td>
            <td class="text-end">{{ $rm($overall['billed']) }}</td>
            <td class="text-end">{{ $rm($overall['collected']) }}</td>
            <td class="text-end">{{ $rm($overall['unpaid']) }}</td>
            <td class="text-end">{{ $rm($overall['extra']) }}</td>
            <td class="text-end">{{ $rm($overall['lunch']) }}</td>
            <td class="text-end">{{ $rm($overall['transport']) }}</td>
            <td class="text-end">{{ $rm($overall['other_costs']) }}</td>
            <td class="text-end">{{ $rm($overall['salary']) }}</td>
            <td class="text-end {{ $overall['net'] >= 0 ? 'text-success' : 'text-danger' }}">{{ $rm($overall['net']) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
@endif

{{-- Who takes what, now (a student can be in more than one column). --}}
<div class="card mb-4">
  <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Students by service') }} <span class="text-secondary text-sm font-weight-normal">· {{ __('now') }}</span></h6></div>
  <div class="card-body table-responsive">
    <table class="table table-striped align-middle tb-perf mb-0">
      <thead><tr><th>{{ __('Branch') }}</th><th class="text-center">{{ __('Active students') }}</th>@foreach (\App\Support\BranchPerformance::SERVICES as $label)<th class="text-center">{{ __($label) }}</th>@endforeach</tr></thead>
      <tbody>
        @foreach ($chosen as $b)
          <tr><td>{{ $b->name }}</td><td class="text-center">{{ $heads[$b->id]['students'] }}</td>@foreach (\App\Support\BranchPerformance::SERVICES as $key => $label)<td class="text-center">{{ $services[$b->id][$key] }}</td>@endforeach</tr>
        @endforeach
      </tbody>
      @if ($chosen->count() > 1)
        <tfoot><tr><td>{{ __('Total') }}</td><td class="text-center">{{ $chosenHeads['students'] }}</td>@foreach (\App\Support\BranchPerformance::SERVICES as $key => $label)<td class="text-center">{{ $services->sum($key) }}</td>@endforeach</tr></tfoot>
      @endif
    </table>
    <p class="text-xs text-secondary mt-2 mb-0">{{ __('One student can take more than one service.') }}</p>
  </div>
</div>

<div class="card mb-4">
  <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Month by month') }} <span class="text-secondary text-sm font-weight-normal">· {{ $branchName }}</span></h6></div>
  <div class="card-body">
    <div style="height: 280px"><canvas id="perf-chart"></canvas></div>
    <div class="table-responsive mt-4">
      <table class="table table-striped align-middle tb-perf mb-0">
        <thead>
          <tr>
            <th>{{ __('Month') }}</th>
            <th class="text-end">{{ __('Billed') }}</th>
            <th class="text-end">{{ __('Fees collected') }}</th>
            <th class="text-end">{{ __('Unpaid') }}</th>
            <th class="text-end">{{ __('Other income') }}</th>
            <th class="text-end">{{ __('Lunch') }}</th>
            <th class="text-end">{{ __('Transport') }}</th>
            <th class="text-end">{{ __('Other expenses') }}</th>
            <th class="text-end">{{ __('Salary') }}</th>
            <th class="text-end">{{ __('Net') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($months as $ym => $m)
            <tr>
              <td>{{ \App\Support\BranchPerformance::label($ym) }}</td>
              <td class="text-end">{{ $rm($m['billed']) }}</td>
              <td class="text-end">{{ $rm($m['collected']) }}</td>
              <td class="text-end">{{ $rm($m['unpaid']) }}</td>
              <td class="text-end">{{ $rm($m['extra']) }}</td>
              <td class="text-end">{{ $rm($m['lunch']) }}</td>
              <td class="text-end">{{ $rm($m['transport']) }}</td>
              <td class="text-end">{{ $rm($m['other_costs']) }}</td>
              <td class="text-end">{{ $rm($m['salary']) }}</td>
              <td class="text-end font-weight-bold {{ $m['net'] >= 0 ? 'text-success' : 'text-danger' }}">{{ $rm($m['net']) }}</td>
            </tr>
          @endforeach
        </tbody>
        <tfoot>
          <tr>
            <td>{{ __('Total') }}</td>
            <td class="text-end">{{ $rm($summary['billed']) }}</td>
            <td class="text-end">{{ $rm($summary['collected']) }}</td>
            <td class="text-end">{{ $rm($summary['unpaid']) }}</td>
            <td class="text-end">{{ $rm($summary['extra']) }}</td>
            <td class="text-end">{{ $rm($summary['lunch']) }}</td>
            <td class="text-end">{{ $rm($summary['transport']) }}</td>
            <td class="text-end">{{ $rm($summary['other_costs']) }}</td>
            <td class="text-end">{{ $rm($summary['salary']) }}</td>
            <td class="text-end {{ $summary['net'] >= 0 ? 'text-success' : 'text-danger' }}">{{ $rm($summary['net']) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
    <p class="text-xs text-secondary mt-3 mb-0">{{ __('Fees are counted in the month they were billed for. Net = fees collected + other income - lunch - transport - other expenses - salary.') }}</p>
  </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    var el = document.getElementById('perf-chart');
    if (!el || !window.Chart) return;
    var rows = @json($chart);
    new Chart(el, {
      type: 'bar',
      data: {
        labels: rows.map(function (r) { return r.label; }),
        datasets: [
          { label: @json(__('Income')), data: rows.map(function (r) { return r.income; }), backgroundColor: '#2f9e6e', borderRadius: 4, order: 2 },
          { label: @json(__('Costs')), data: rows.map(function (r) { return r.costs; }), backgroundColor: '#d9534f', borderRadius: 4, order: 2 },
          { label: @json(__('Net')), data: rows.map(function (r) { return r.net; }), type: 'line', borderColor: '#3b6fd8', backgroundColor: '#3b6fd8', tension: 0.3, order: 1 }
        ]
      },
      options: {
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { ticks: { callback: function (v) { return 'RM ' + v.toLocaleString(); } } } }
      }
    });
  })();
</script>
@endpush
