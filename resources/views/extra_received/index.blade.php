@extends('layouts.app')

@section('title', __('Other income'))

@section('body')
@php
  $rm = fn ($v) => number_format((float) $v, 2);
  $date = \Carbon\Carbon::createFromFormat('Y-m-d', $ym.'-01');
  $toBank = $rows->filter(fn ($r) => $r->bank_tx)->sum('amount');
@endphp
{{-- 1. Which month and branch --}}
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
  <div>
    <h4 class="font-weight-bolder mb-0">{{ __('Other income') }} {{ $date->format('m/Y') }}</h4>
  </div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <a href="{{ route('extra_received.index', ['month' => $date->copy()->subMonth()->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Previous month') }}">&lsaquo;</a>
    <form method="GET" action="{{ route('extra_received.index') }}"><input type="month" class="form-control form-control-sm" name="month" value="{{ $ym }}" onchange="this.form.submit()" aria-label="{{ __('Month received') }}"></form>
    <a href="{{ route('extra_received.index', ['month' => $date->copy()->addMonth()->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Next month') }}">&rsaquo;</a>
    <a href="{{ route('extra_received.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add income') }}</a>
  </div>
</div>
<p class="text-sm text-secondary mb-3"><i class="fa-solid fa-circle-info me-1"></i>{{ __('School fees are on Monthly Account; this page is for other money received, e.g. room rent.') }}</p>

{{-- 2. The month at a glance --}}
<div class="row g-3 mb-3">
  @foreach ([
    [__('Received this month'), 'RM '.$rm($rows->sum('amount')), __(':n entries', ['n' => $rows->count()]), 'fa-hand-holding-dollar', 'text-success'],
    [__('Into bank / cash'), 'RM '.$rm($toBank), __('Cash').' RM '.$rm($rows->sum('amount') - $toBank), 'fa-building-columns', ''],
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

{{-- 3. Everything received this month --}}
<div class="card">
  <div class="card-header pb-0">
    <h6 class="mb-1">{{ __('All income this month') }}</h6>
    @if ($byCategory->isNotEmpty())
      <p class="mb-0">@foreach ($byCategory as $label => $sum)<span class="badge bg-light text-dark me-1 mb-1">{{ $label }} · RM {{ $rm($sum) }}</span>@endforeach</p>
    @endif
  </div>
  <div class="card-body pt-3">
    <div class="table-responsive">
      <table id="income-table" class="table table-striped align-middle tb-list mb-0">
        <thead>
          <tr>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('Date') }}</th>
            <th>{{ __('Received from') }}</th>
            <th>{{ __('What for') }}</th>
            <th>{{ __('Type') }}</th>
            <th>{{ __('Covers') }}</th>
            <th class="text-end">{{ __('Amount') }} (RM)</th>
            <th>{{ __('Paid into') }}</th>
            <th class="no-sort"></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($rows as $c)
            <tr>
              @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
              <td class="text-nowrap" data-order="{{ $c->received_date?->format('Ymd') }}">{{ $c->received_date?->format('d/m/Y') ?? $c->month_name }}</td>
              <td>{{ $c->payer }}</td>
              <td style="word-break:break-word">{{ $c->title }}@if ($c->description)<div class="text-xs text-secondary">{{ $c->description }}</div>@endif</td>
              <td>{{ $c->categoryLabel() }}</td>
              <td class="text-sm">{{ $c->coversText() }}</td>
              <td class="text-end">{{ $rm($c->amount) }}</td>
              <td class="text-sm">{{ $c->bank_tx ? trim(($c->bank_tx->bankAccount?->bank?->name ?? '').' '.$c->bank_tx->bankAccount?->account_name) : __('Cash') }}</td>
              <td class="text-end tb-act">
                <a href="{{ route('extra_received.edit', $c) }}" title="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
                <a href="{{ route('extra_received.create', ['copy' => $c->id]) }}" title="{{ __('Next payment (copy this)') }}"><i class="fa-solid fa-copy"></i></a>
                <button type="button" title="{{ __('Delete') }}" onclick="if(confirm(@json(__('Delete this income?')))){ window.location.href='{{ route('extra_received.destroy', $c) }}' }"><i class="fas fa-trash-alt"></i></button>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#income-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('Nothing received this month.')]]])
@endsection
