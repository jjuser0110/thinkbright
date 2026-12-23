@extends('layouts.app')
@section('title', __('Monthly Account'))

@section('body')
<x-page-header :title="__('Monthly Account')" :subtitle="__('Open a month to bill every student.')">
  <a href="{{ route('account_month.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('New month') }}</a>
</x-page-header>
{{-- One row per month. Open a month to bill every student (new students are added when it opens). --}}
<x-filter-row table="#account-months" />
<div class="card">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <div>
      <h6 class="tb-card-title mb-0">{{ __('Months') }}</h6>
      <p class="text-xs text-secondary mb-0">{{ __('Paid: the bills of that month that are paid, whenever they were paid (bills are paid in advance). For money by the day it came in, see Reports > Receipts.') }}</p>
    </div>
  </div>
  <div class="card-body p-3">
    <div class="table-responsive">
      <table id="account-months" class="table table-striped align-middle tb-list mb-0">
        <thead>
          <tr>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('Month') }}</th>
            <th>{{ __('Year') }}</th>
            <th class="text-center">{{ __('Students') }}</th>
            <th class="text-end">{{ __('Total billed') }} (RM)</th>
            <th class="text-end">{{ __('Paid') }} (RM)</th>
            <th class="text-end">{{ __('Not paid yet') }} (RM)</th>
            <th class="no-sort text-end">{{ __('Action') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($account_month as $c)
            @php $unpaid = (float) $c->total - (float) $c->paid; @endphp
            <tr>
              @allbranches<td class="text-sm">{{ $c->branch?->name }}</td>@endallbranches
              <td data-order="{{ sprintf('%04d%02d', $c->year, $c->month) }}">{{ \Carbon\Carbon::create((int) $c->year, (int) $c->month, 1)->translatedFormat('F') }}</td>
              <td>{{ $c->year }}</td>
              <td class="text-center">{{ $c->count }}</td>
              <td class="text-end">{{ number_format((float) $c->total, 2) }}</td>
              <td class="text-end text-success">{{ number_format((float) $c->paid, 2) }}</td>
              <td class="text-end">@if ($unpaid > 0)<span class="text-warning fw-bold">{{ number_format($unpaid, 2) }}</span>@else<span class="text-secondary">0.00</span>@endif</td>
              <td class="text-end"><x-actions>
                <a href="{{ route('account_month.edit', $c) }}" title="{{ __('Open') }}" aria-label="{{ __('Open') }}"><i class="fas fa-pencil-alt"></i></a>
                <form method="post" action="{{ route('account_month.destroy', $c) }}" class="d-inline" data-confirm="{{ __('Delete this month and all its bills?') }}">@csrf<button type="submit" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button></form>
              </x-actions></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>

@include('layouts.partials.datatables', ['table' => '#account-months', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']], 'language' => ['emptyTable' => __('No months yet. Press "New month" to start.')]]])
@endsection
