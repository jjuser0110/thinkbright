@extends('layouts.app')
@section('title', __('Payroll'))

@section('body')
<x-page-header :title="__('Payroll')" :subtitle="__('One row per month. Open a month to see every teacher, pay them and print payslips.')">
  @if ($next)<a href="{{ route('salary.run', ['month' => $next]) }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('New month') }} ({{ \Carbon\Carbon::createFromFormat('Y-m-d', $next.'-01')->format('M Y') }})</a>@endif
</x-page-header>
{{-- Salary: one row per month, like Monthly Account. "Open" shows that month's sheet (every teacher, pay, payslips). --}}
@if ($months->isNotEmpty())
  @php $latest = $months->sortByDesc('ym')->first(); @endphp
  <div class="tb-stats mb-4">
    <x-stat-card icon="payroll" :label="__('Latest month')" :value="'RM '.number_format($latest['total'], 2)" :sub="__(\Carbon\Carbon::createFromFormat('Y-m-d', $latest['ym'].'-01')->format('F')).' '.substr($latest['ym'], 0, 4).' · '.trans_choice(':count teacher|:count teachers', $latest['count'])" />
    <x-stat-card icon="fa-circle-check" :label="__('Paid (latest month)')" :value="'RM '.number_format($latest['paid'], 2)" />
    <x-stat-card icon="fa-hourglass-half" :label="__('Waiting to be paid')" :value="'RM '.number_format($months->sum('unpaid'), 2)" :sub="__('All months')" />
  </div>
@endif
<x-filter-row table="#salary-months" :placeholder="__('Search month or branch...')" />
<div class="card">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Months') }}</h2>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="salary-months" class="table table-striped align-middle tb-list mb-0">
        <thead>
          <tr>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('Month') }}</th>
            <th>{{ __('Year') }}</th>
            <th class="text-center">{{ __('Teachers') }}</th>
            <th class="text-end">{{ __('Total net pay') }} (RM)</th>
            <th class="text-end">{{ __('Paid') }} (RM)</th>
            <th class="text-end">{{ __('Not paid yet') }} (RM)</th>
            <th class="no-sort text-end">{{ __('Action') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($months as $m)
            <tr>
              @allbranches<td class="text-sm">{{ $m['branches']->join(', ') }}</td>@endallbranches
              <td data-order="{{ $m['ym'] }}">{{ __(\Carbon\Carbon::createFromFormat('Y-m-d', $m['ym'].'-01')->format('F')) }}</td>
              <td>{{ substr($m['ym'], 0, 4) }}</td>
              <td class="text-center">{{ $m['count'] }}</td>
              <td class="text-end">{{ number_format($m['total'], 2) }}</td>
              <td class="text-end text-success">{{ number_format($m['paid'], 2) }}</td>
              <td class="text-end">@if ($m['unpaidCount'])<span class="text-warning fw-bold">{{ number_format($m['unpaid'], 2) }}</span> <span class="text-xs text-secondary">({{ trans_choice(':count teacher|:count teachers', $m['unpaidCount']) }})</span>@else<span class="text-secondary">0.00</span>@endif</td>
              <td class="text-end"><x-actions><a href="{{ route('salary.run', ['month' => $m['ym']]) }}" title="{{ __('Open') }}" aria-label="{{ __('Open') }}"><i class="fas fa-pencil-alt"></i></a>
                @if ($m['paid'] > 0 || $m['unpaidCount'] < $m['count'])
                  <button type="button" class="tb-act-danger" disabled title="{{ __('Some salaries are paid: cannot delete the whole month') }}"><i class="fas fa-trash-alt"></i></button>
                @else
                  <form method="POST" action="{{ route('salary.destroy_month', $m['ym']) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete payroll for this month? Nobody has been paid yet.')))">@csrf<button class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>
                @endif
              </x-actions></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>

@include('layouts.partials.datatables', ['table' => '#salary-months', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']], 'language' => ['emptyTable' => __('No salaries yet. Press "New month" to start.')]]])
@endsection
