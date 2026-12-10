@extends('layouts.app')
@section('title', __('Payroll'))

@section('body')
<x-page-header :title="__('Payroll')">
  <a href="{{ route('salary.run', ['month' => $next]) }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('New month') }} ({{ \Carbon\Carbon::createFromFormat('Y-m-d', $next.'-01')->format('M Y') }})</a>
</x-page-header>
{{-- Salary: one row per month, like Monthly Account. "Open" shows that month's sheet (every teacher, pay, payslips). --}}
<div class="card">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <h6 class="tb-card-title">{{ __('Months') }}</h6>
  </div>
  <div class="card-body p-3">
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
            <th class="no-sort"></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($months as $m)
            <tr>
              @allbranches<td class="text-sm">{{ $m['branches']->join(', ') }}</td>@endallbranches
              <td data-order="{{ $m['ym'] }}">{{ \Carbon\Carbon::createFromFormat('Y-m-d', $m['ym'].'-01')->format('F') }}</td>
              <td>{{ substr($m['ym'], 0, 4) }}</td>
              <td class="text-center">{{ $m['count'] }}</td>
              <td class="text-end">{{ number_format($m['total'], 2) }}</td>
              <td class="text-end text-success">{{ number_format($m['paid'], 2) }}</td>
              <td class="text-end">@if ($m['unpaidCount'])<span class="text-warning fw-bold">{{ number_format($m['unpaid'], 2) }}</span> <span class="text-xs text-secondary">({{ trans_choice(':count teacher|:count teachers', $m['unpaidCount']) }})</span>@else<span class="text-secondary">0.00</span>@endif</td>
              <td class="text-end tb-act"><a href="{{ route('salary.run', ['month' => $m['ym']]) }}" title="{{ __('Open') }}" aria-label="{{ __('Open') }}"><i class="fas fa-pencil-alt"></i></a>
                @if ($m['paid'] > 0 || $m['unpaidCount'] < $m['count'])
                  <button type="button" disabled title="{{ __('Some salaries are paid: cannot delete the whole month') }}" style="opacity:.35"><i class="fas fa-trash-alt"></i></button>
                @else
                  <form method="POST" action="{{ route('salary.destroy_month', $m['ym']) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete payroll for this month? Nobody has been paid yet.')))">@csrf<button title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>

@include('layouts.partials.datatables', ['table' => '#salary-months', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']], 'language' => ['emptyTable' => __('No salaries yet. Press "New month" to start.')]]])
@endsection
