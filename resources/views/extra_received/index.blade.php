@extends('layouts.app')

@section('title', __('Other income'))

@section('body')
@php($rm = fn ($v) => number_format((float) $v, 2))
<div class="card">
  <div class="card-header pb-0">
    <form method="GET" action="{{ route('extra_received.index') }}" class="d-flex flex-wrap gap-2 align-items-end justify-content-between">
      <div>
        <label class="form-label" for="month">{{ __('Month received') }}</label>
        <input type="month" class="form-control form-control-sm" id="month" name="month" value="{{ $ym }}" onchange="this.form.submit()">
      </div>
      <a href="{{ route('extra_received.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add income') }}</a>
    </form>
    <p class="mt-3 mb-1"><strong>{{ __('Total this month') }}: RM {{ $rm($rows->sum('amount')) }}</strong></p>
    <p class="text-sm text-secondary mb-0">
      @forelse ($byCategory as $label => $sum)<span class="text-nowrap">{{ $label }} {{ $rm($sum) }}</span>@if (! $loop->last) · @endif
      @empty {{ __('Nothing received this month.') }} @endforelse
      <span class="d-block text-xs">{{ __('School fees are on Monthly Account; this page is for other money received, e.g. room rent.') }}</span>
    </p>
  </div>
  <div class="card-body pt-3">
    <div class="table-responsive">
      <table id="income-table" class="table table-sm table-striped align-middle tb-list">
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
              <td class="text-nowrap">
                <a href="{{ route('extra_received.edit', $c) }}" title="{{ __('Edit') }}" class="me-2"><i class="fas fa-pencil-alt"></i></a>
                <a href="{{ route('extra_received.create', ['copy' => $c->id]) }}" title="{{ __('Next payment (copy this)') }}" class="me-2"><i class="fa-solid fa-copy"></i></a>
                <button type="button" class="btn btn-link p-0 m-0 text-secondary" title="{{ __('Delete') }}" onclick="if(confirm(@json(__('Delete this income?')))){ window.location.href='{{ route('extra_received.destroy', $c) }}' }"><i class="fas fa-trash-alt"></i></button>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#income-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]]]])
@endsection
