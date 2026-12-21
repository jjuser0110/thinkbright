@extends('layouts.app')

@section('title', __('Expenses'))

@section('body')
@php
  $rm = fn ($v) => number_format((float) $v, 2);
  $date = \Carbon\Carbon::createFromFormat('Y-m-d', $ym.'-01');
  $billsDone = $regular->filter(fn ($r) => $r->recorded || $r->isSkipped($ym));
  $billsLeft = $regular->count() - $billsDone->count();
  $billsLeftRm = $regular->reject(fn ($r) => $r->recorded || $r->isSkipped($ym))->sum(fn ($r) => (float) $r->amount);
@endphp
{{-- 1. Which month and branch --}}
<x-page-header :title="__('Expenses').' '.$date->format('m/Y')" :subtitle="__('Monthly bills, lunch, transport and other branch spending.')">
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <a href="{{ route('payment.index', ['month' => $date->copy()->subMonth()->format('Y-m'), 'tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Previous month') }}">&lsaquo;</a>
    <form method="GET" action="{{ route('payment.index') }}"><input type="hidden" name="tab" value="{{ $tab }}">
      <input type="month" class="form-control form-control-sm" name="month" value="{{ $ym }}" onchange="this.form.submit()" aria-label="{{ __('Month') }}"></form>
    <a href="{{ route('payment.index', ['month' => $date->copy()->addMonth()->format('Y-m'), 'tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Next month') }}">&rsaquo;</a>
    <a href="{{ route('payment.create') }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add expense') }}</a>
  </div>
</x-page-header>

{{-- 2. The month at a glance --}}
<div class="tb-stats">
  @foreach ([
    [__('Spent this month'), 'RM '.$rm($all->sum('amount')), __(':n entries', ['n' => $all->count()]), 'fa-receipt', ''],
    [__('Monthly bills'), $regular->isEmpty() ? '-' : __(':done of :total done', ['done' => $billsDone->count(), 'total' => $regular->count()]),
      $billsLeft ? __(':n still to pay', ['n' => $billsLeft]).($billsLeftRm ? ' · RM '.$rm($billsLeftRm) : '') : ($regular->isEmpty() ? __('none set up yet') : __('all done')), 'fa-list-check', $billsLeft ? 'text-warning' : 'text-success'],
    [__('Biggest'), $byCategory->keys()->first() ?? '-', $byCategory->isNotEmpty() ? 'RM '.$rm($byCategory->first()) : '', 'fa-chart-pie', ''],
  ] as [$label, $value, $sub, $icon, $color])
    <div class="tb-stat"><div class="tb-stat-head"><span class="tb-stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span><span class="tb-stat-label">{{ $label }}</span></div>
      <div class="tb-stat-value {{ $color }}">{{ $value }}</div>
      @if ($sub)<div class="tb-stat-sub">{{ $sub }}</div>@endif
    </div>
  @endforeach
</div>

{{-- 3. Monthly bills to tick off --}}
@include('payment._regular')

{{-- 4. Everything spent this month: search on the left, category chips on the right --}}
<x-filter-row table="#expense-table" :placeholder="__('Search expenses, branch or category...')" id="all-expenses">
  <nav class="tb-chips" aria-label="{{ __('Category') }}">
    <a class="{{ $tab === 'all' ? 'active' : '' }}" href="{{ route('payment.index', ['month' => $ym]) }}#all-expenses">{{ __('All') }} ({{ $all->count() }})</a>
    @foreach (\App\Models\Payment::TABS as $key => [$label])
      <a class="{{ $tab === $key ? 'active' : '' }}" href="{{ route('payment.index', ['month' => $ym, 'tab' => $key]) }}#all-expenses">{{ __($label) }} ({{ $all->filter(fn ($p) => $p->tab() === $key)->count() }})</a>
    @endforeach
  </nav>
</x-filter-row>
@if ($tab === 'lunch')@include('payment._caterer')@endif
<div class="card">
  {{-- Title and the total of what is listed, on one line --}}
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('All expenses this month') }}</h2>
    <div class="text-sm">
      @if ($tab !== 'all')
        <strong>{{ __(\App\Models\Payment::TABS[$tab][0]) }} {{ __('total') }}: RM {{ $rm($payment->sum('amount')) }}</strong> <span class="text-secondary">({{ $payment->count() }})</span>
      @else
        <strong>{{ __('Total') }}: RM {{ $rm($all->sum('amount')) }}</strong> <span class="text-secondary">({{ $all->count() }})</span>
      @endif
    </div>
  </div>
  {{-- Where the money went, by category (whole month) --}}
  @if ($byCategory->isNotEmpty())
    <div class="tb-card-strip">
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="tb-overline">{{ __('By category') }}</span>
        @foreach ($byCategory as $label => $sum)<span class="tb-status tb-status-neutral">{{ $label }} · RM {{ $rm($sum) }}</span>@endforeach
      </div>
    </div>
  @endif
  <div class="card-body">
    <div class="table-responsive">
      <table id="expense-table" class="table table-sm table-striped align-middle tb-list tb-stack-sm">
        <thead>
          <tr>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('Date') }}</th>
            <th>{{ __('What') }}</th>
            <th>{{ __('Category') }}</th>
            <th class="text-end">{{ __('Amount') }} (RM)</th>
            <th>{{ __('Paid from') }}</th>
            <th class="no-sort text-end">{{ __('Action') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($lunchPaid as $m)@include('payment._lunch_paid')@endforeach
          @foreach ($rows as $c)
            <tr>
              @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
              @php($when = $c->bank_tx ? \Carbon\Carbon::parse($c->bank_tx->date) : $c->created_at)
              <td class="text-nowrap" data-order="{{ $when?->format('Ymd') }}">{{ $when?->format('d M') }}</td>
              <td style="word-break:break-word">{{ $c->shownTitle() }}@if ($c->description && ! $c->hidesPerson())<div class="text-xs text-secondary">{{ $c->description }}</div>@endif</td>
              <td><span class="tb-status tb-status-neutral">{{ $c->categoryLabel() }}</span></td>
              <td class="text-end font-weight-bold" style="font-variant-numeric:tabular-nums">{{ $rm($c->amount) }}</td>
              <td class="text-sm">@if ($c->bank_tx)<i class="fa-solid fa-building-columns text-secondary me-1"></i>{{ trim(($c->bank_tx->bankAccount?->bank?->name ?? '').' '.$c->bank_tx->bankAccount?->account_name) }}@elseif ($c->unpaid)<x-status tone="warning" :label="__('Unpaid')" />
                @else<i class="fa-solid fa-money-bill text-secondary me-1"></i>{{ __('Cash') }}@endif</td>
              <td class="text-nowrap text-end">
                @if ($c->isAuto())
                  @if ($page = $c->sourcePage())
                    <a href="{{ $page[1] }}" class="text-sm" title="{{ __('Made automatically. Change it on its own page.') }}"><i class="fa-solid fa-lock me-1"></i>{{ $page[0] }}</a>
                  @else
                    <i class="fa-solid fa-lock text-secondary"></i>
                  @endif
                @else
                  <x-actions>
                    <a href="{{ route('payment.edit', $c) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
                    <form method="post" action="{{ route('payment.destroy', $c) }}" class="d-inline" data-confirm="{{ __('Delete this expense?') }}">@csrf<button type="submit" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>
                  </x-actions>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>

@include('layouts.partials.datatables', ['table' => '#expense-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]]]])
@endsection
