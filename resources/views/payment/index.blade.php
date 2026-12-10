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
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
  <div>
    <h4 class="font-weight-bolder mb-0">{{ __('Expenses') }} {{ $date->format('m/Y') }}</h4>
    @include('branch._switch')
  </div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <a href="{{ route('payment.index', ['month' => $date->copy()->subMonth()->format('Y-m'), 'tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Previous month') }}">&lsaquo;</a>
    <form method="GET" action="{{ route('payment.index') }}"><input type="hidden" name="tab" value="{{ $tab }}">
      <input type="month" class="form-control form-control-sm" name="month" value="{{ $ym }}" onchange="this.form.submit()" aria-label="{{ __('Month') }}"></form>
    <a href="{{ route('payment.index', ['month' => $date->copy()->addMonth()->format('Y-m'), 'tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Next month') }}">&rsaquo;</a>
    <a href="{{ route('payment.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add expense') }}</a>
  </div>
</div>

{{-- 2. The month at a glance --}}
<div class="row g-3 mb-3">
  @foreach ([
    [__('Spent this month'), 'RM '.$rm($all->sum('amount')), __(':n entries', ['n' => $all->count()]), 'fa-receipt', ''],
    [__('Monthly bills'), $regular->isEmpty() ? '-' : __(':done of :total done', ['done' => $billsDone->count(), 'total' => $regular->count()]),
      $billsLeft ? __(':n still to pay', ['n' => $billsLeft]).($billsLeftRm ? ' · RM '.$rm($billsLeftRm) : '') : ($regular->isEmpty() ? __('none set up yet') : __('all done')), 'fa-list-check', $billsLeft ? 'text-warning' : 'text-success'],
    [__('Biggest'), $byCategory->keys()->first() ?? '-', $byCategory->isNotEmpty() ? 'RM '.$rm($byCategory->first()) : '', 'fa-chart-pie', ''],
  ] as [$label, $value, $sub, $icon, $color])
    <div class="col-12 col-md-4">
      <div class="card h-100"><div class="card-body p-3">
        <p class="text-xs mb-1 text-secondary text-uppercase font-weight-bold"><i class="fa-solid {{ $icon }} me-1"></i>{{ $label }}</p>
        <h5 class="mb-0 {{ $color }}">{{ $value }}</h5>
        @if ($sub)<p class="text-xs text-secondary mb-0">{{ $sub }}</p>@endif
      </div></div>
    </div>
  @endforeach
</div>

{{-- 3. Monthly bills to tick off --}}
@include('payment._regular')

{{-- 4. Everything spent this month --}}
<div class="card">
  <div class="card-header pb-0">
    <h6 class="mb-1">{{ __('All expenses this month') }}</h6>
    @if ($byCategory->isNotEmpty())
      <p class="mb-2">@foreach ($byCategory as $label => $sum)<span class="badge bg-light text-dark me-1 mb-1">{{ $label }} · RM {{ $rm($sum) }}</span>@endforeach</p>
    @endif
    <ul class="nav nav-tabs">
      <li class="nav-item"><a class="nav-link {{ $tab === 'all' ? 'active' : '' }}" href="{{ route('payment.index', ['month' => $ym]) }}">{{ __('All') }} ({{ $all->count() }})</a></li>
      @foreach (\App\Models\Payment::TABS as $key => [$label])
        <li class="nav-item"><a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('payment.index', ['month' => $ym, 'tab' => $key]) }}">{{ __($label) }} ({{ $all->filter(fn ($p) => $p->tab() === $key)->count() }})</a></li>
      @endforeach
    </ul>
  </div>
  <div class="card-body pt-3">
    @if ($tab !== 'all')
      <p class="text-sm mb-2"><strong>{{ __(\App\Models\Payment::TABS[$tab][0]) }} {{ __('total') }}: RM {{ $rm($payment->sum('amount')) }}</strong> ({{ $payment->count() }})</p>
    @endif
    <div class="table-responsive">
      <table id="expense-table" class="table table-sm table-striped align-middle tb-list">
        <thead>
          <tr>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('Date') }}</th>
            <th>{{ __('What') }}</th>
            <th>{{ __('Category') }}</th>
            <th class="text-end">{{ __('Amount') }} (RM)</th>
            <th>{{ __('Paid from') }}</th>
            <th class="no-sort"></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($payment as $c)
            <tr>
              @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
              @php($when = $c->bank_tx ? \Carbon\Carbon::parse($c->bank_tx->date) : $c->created_at)
              <td class="text-nowrap" data-order="{{ $when?->format('Ymd') }}">{{ $when?->format('d/m') }}</td>
              <td style="word-break:break-word">{{ $c->title }}@if ($c->description)<div class="text-xs text-secondary">{{ $c->description }}</div>@endif</td>
              <td>{{ $c->categoryLabel() }}</td>
              <td class="text-end">{{ $rm($c->amount) }}</td>
              <td class="text-sm">{{ $c->bank_tx ? trim(($c->bank_tx->bankAccount?->bank?->name ?? '').' '.$c->bank_tx->bankAccount?->account_name) : __('Cash') }}</td>
              <td class="text-nowrap">
                @if ($c->isAuto())
                  @if ($page = $c->sourcePage())
                    <a href="{{ $page[1] }}" class="text-sm" title="{{ __('Made automatically. Change it on its own page.') }}"><i class="fa-solid fa-lock me-1"></i>{{ $page[0] }}</a>
                  @else
                    <i class="fa-solid fa-lock text-secondary"></i>
                  @endif
                @else
                  <a href="{{ route('payment.edit', $c) }}" title="{{ __('Edit') }}" class="me-2"><i class="fas fa-pencil-alt"></i></a>
                  <button type="button" class="btn btn-link p-0 m-0 text-secondary" title="{{ __('Delete') }}" onclick="if(confirm(@json(__('Delete this expense?')))){ window.location.href='{{ route('payment.destroy', $c) }}' }"><i class="fas fa-trash-alt"></i></button>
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
