@extends('layouts.app')

@section('title', __('Expenses'))

@section('body')
@php($rm = fn ($v) => number_format((float) $v, 2))
@include('payment._regular')
<div class="card">
  <div class="card-header pb-0">
    <form method="GET" action="{{ route('payment.index') }}" class="d-flex flex-wrap gap-2 align-items-end justify-content-between">
      <div>
        <label class="form-label" for="month">{{ __('Month') }}</label>
        <input type="month" class="form-control form-control-sm" id="month" name="month" value="{{ $ym }}" onchange="this.form.submit()">
        <input type="hidden" name="tab" value="{{ $tab }}">
      </div>
      <a href="{{ route('payment.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add expense') }}</a>
    </form>
    <p class="mt-3 mb-1"><strong>{{ __('Total this month') }}: RM {{ $rm($all->sum('amount')) }}</strong></p>
    <p class="text-sm text-secondary mb-2">
      @forelse ($byCategory as $label => $sum)
        <span class="text-nowrap">{{ $label }} {{ $rm($sum) }}</span>@if (! $loop->last) · @endif
      @empty
        {{ __('Nothing spent yet this month.') }}
      @endforelse
    </p>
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
