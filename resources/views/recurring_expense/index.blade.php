@extends('layouts.app')

@section('title', __('Monthly bills'))

@section('body')
<x-page-header :subtitle="__('Bills you pay every month, like rent, internet or driver pay.')" :title="__('Monthly bills')">
  <a href="{{ route('recurring_expense.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add monthly bill') }}</a>
</x-page-header>
<x-filter-row table="#bills-table" />
<div class="card">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div>
      <ol class="text-sm text-secondary mb-0 mt-1 ps-3">
        <li>{{ __('Add each bill you pay regularly once: rent, internet, electricity, driver pay.') }}</li>
        <li>{{ __('Every month it waits on the Expenses page as "to pay".') }}</li>
        <li>{{ __('When you pay, check the amount and press Paid. It is recorded as an expense (and taken from the bank account).') }}</li>
      </ol>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="bills-table" class="table table-striped align-middle tb-list mb-0">
        <thead><tr>
          @allbranches<th>{{ __('Branch') }}</th>@endallbranches
          <th>{{ __('What') }}</th><th>{{ __('Category') }}</th><th class="text-end">{{ __('Amount') }} (RM)</th><th>{{ __('How often') }}</th><th>{{ __('Paid from') }}</th><th>{{ __('From') }}</th><th class="no-sort text-end">{{ __('Action') }}</th>
        </tr></thead>
        <tbody>
          @foreach ($items as $r)
            <tr class="{{ $r->is_active ? '' : 'text-secondary' }}">
              @allbranches<td>{{ $r->branch?->name }}</td>@endallbranches
              <td>{{ $r->title }}@unless ($r->is_active) <x-status tone="neutral" :label="__('Paused')" />@endunless</td>
              <td>{{ $r->categoryLabel() }}</td>
              <td class="text-end">{{ $r->amount !== null ? number_format((float) $r->amount, 2) : '-' }}@if ($r->amount_varies)<div class="text-xs text-secondary">{{ __('changes each time') }}</div>@endif</td>
              <td>{{ $r->everyLabel() }} · {{ __('day :d', ['d' => $r->day]) }}</td>
              <td class="text-sm">{{ $r->bankAccount ? trim($r->bankAccount->bank?->name.' '.$r->bankAccount->account_name) : __('Cash') }}</td>
              <td class="text-sm">{{ $r->start_ym }}@if ($r->end_ym) – {{ $r->end_ym }}@endif</td>
              <td class="text-end"><x-actions>
                <a href="{{ route('recurring_expense.edit', $r) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
                <form method="POST" action="{{ route('recurring_expense.destroy', $r) }}" class="d-inline" onsubmit="return confirm(@js(__('Remove this regular expense? Expenses already recorded stay.')))">@csrf
                  <button class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button>
                </form>
              </x-actions></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#bills-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('No monthly bills yet.')]]])
@endsection
