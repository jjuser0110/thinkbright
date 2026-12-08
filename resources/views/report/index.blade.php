@extends('layouts.app')

@section('title', __('Reports'))

@php
  $rm = fn ($v) => number_format((float) $v, 2);
  $ymLabel = fn ($y, $m) => \Carbon\Carbon::create((int) $y, (int) $m, 1)->format('M Y');
@endphp

@push('styles')
<style>
  .tb-rep td, .tb-rep th { padding: .35rem .6rem !important; font-size: .8rem !important; white-space: nowrap; }
  .tb-rep .num { text-align: right; font-variant-numeric: tabular-nums; }
  .tb-rep tfoot td, .tb-rep tfoot th { font-weight: 700; border-top: 2px solid #dee2e6; }
</style>
@endpush

@section('body')
<div class="card mb-3">
  <div class="card-body py-3">
    <div class="d-flex flex-wrap gap-1 mb-3">
      @foreach (\App\Http\Controllers\ReportController::TYPES as $key => $label)
        <a href="{{ request()->fullUrlWithQuery(['type' => $key]) }}" class="btn btn-sm mb-0 {{ $type === $key ? 'bg-gradient-primary text-white' : 'btn-outline-secondary' }}">{{ __($label) }}</a>
      @endforeach
    </div>
    <form method="GET" action="{{ route('report.index') }}" class="row g-2 align-items-end">
      <input type="hidden" name="type" value="{{ $type }}">
      <div class="col-md-2"><label class="form-label" for="from">{{ __('From month') }}</label><input type="month" class="form-control" id="from" name="from" value="{{ $from }}"></div>
      <div class="col-md-2"><label class="form-label" for="to">{{ __('To month') }}</label><input type="month" class="form-control" id="to" name="to" value="{{ $to }}"></div>
      @if ($canChoose)
        <div class="col-md-2"><label class="form-label" for="branch">{{ __('Branch') }}</label>
          <select class="form-select" id="branch" name="branch">
            <option value="">{{ __('All branches') }}</option>
            @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>@endforeach
          </select>
        </div>
      @endif
      @if ($type === 'expenses')
        <div class="col-md-2"><label class="form-label" for="category">{{ __('Category') }}</label>
          <select class="form-select" id="category" name="category">
            <option value="">{{ __('All') }}</option>
            @foreach (\App\Models\Payment::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ __($l) }}</option>@endforeach
          </select>
        </div>
      @endif
      @if (in_array($type, ['billing', 'payroll'], true))
        <div class="col-md-2"><label class="form-label" for="status">{{ __('Status') }}</label>
          <select class="form-select" id="status" name="status">
            <option value="">{{ __('All') }}</option>
            <option value="paid" @selected(($filters['status'] ?? '') === 'paid')>{{ __('Paid') }}</option>
            <option value="unpaid" @selected(($filters['status'] ?? '') === 'unpaid')>{{ __('Unpaid') }}</option>
          </select>
        </div>
      @endif
      @if ($type === 'billing')
        <div class="col-md-2"><label class="form-label" for="q">{{ __('Student') }}</label><input type="search" class="form-control" id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
      @endif
      <div class="col-md-2"><button class="btn btn-primary mb-0">{{ __('Show') }}</button></div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header pb-0"><h6 class="mb-0">{{ __(\App\Http\Controllers\ReportController::TYPES[$type]) }} <span class="text-sm text-secondary font-weight-normal">· {{ $from === $to ? $from : $from.' – '.$to }}</span></h6></div>
  <div class="card-body">
    <div class="table-responsive">
    @switch($type)
      @case('summary')
        <table class="table tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th class="num">{{ __('Billed') }}</th><th class="num">{{ __('Fees collected') }}</th><th class="num">{{ __('Extra income') }}</th><th class="num">{{ __('Expenses') }}</th><th class="num">{{ __('Food') }}</th><th class="num">{{ __('Salaries') }}</th><th class="num">{{ __('Net') }}</th><th class="num">{{ __('Unpaid') }}</th></tr></thead>
          <tbody>
            @foreach ($months as $ymKey => $m)
              <tr><td>{{ \App\Support\BranchPerformance::label($ymKey) }}</td><td class="num">{{ $rm($m['billed']) }}</td><td class="num">{{ $rm($m['collected']) }}</td><td class="num">{{ $rm($m['extra']) }}</td><td class="num">{{ $rm($m['expenses']) }}</td><td class="num">{{ $rm($m['food']) }}</td><td class="num">{{ $rm($m['salary']) }}</td><td class="num {{ $m['net'] < 0 ? 'text-danger' : 'text-success' }}">{{ $rm($m['net']) }}</td><td class="num text-danger">{{ $rm($m['unpaid']) }}</td></tr>
            @endforeach
          </tbody>
          <tfoot><tr><td>{{ __('Total') }}</td><td class="num">{{ $rm($total['billed']) }}</td><td class="num">{{ $rm($total['collected']) }}</td><td class="num">{{ $rm($total['extra']) }}</td><td class="num">{{ $rm($total['expenses']) }}</td><td class="num">{{ $rm($total['food']) }}</td><td class="num">{{ $rm($total['salary']) }}</td><td class="num">{{ $rm($total['net']) }}</td><td class="num">{{ $rm($total['unpaid']) }}</td></tr></tfoot>
        </table>
        <h6 class="mt-4">{{ __('Expenses by category') }}</h6>
        <table class="table tb-rep mb-0 w-auto">
          @forelse ($byCategory as $cat => $sum)
            <tr><td>{{ __(\App\Models\Payment::CATEGORIES[$cat] ?? $cat) }}</td><td class="num">{{ $rm($sum) }}</td></tr>
          @empty
            <tr><td class="text-secondary">{{ __('No expenses.') }}</td></tr>
          @endforelse
          <tr><td>{{ __('Teacher salaries (payroll)') }}</td><td class="num">{{ $rm($total['salary']) }}</td></tr>
        </table>
        @break

      @case('billing')
        <p class="text-xs mb-2">@foreach ($months as $mo)<a href="{{ route('account_month.view', $mo) }}" class="me-2">{{ __('View & copy') }} {{ $ymLabel($mo->year, $mo->month) }}</a>@endforeach</p>
        <table class="table tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Student') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Paid on') }}</th></tr></thead>
          <tbody>
            @foreach ($accounts as $a)
              <tr><td>{{ $a->month ? $ymLabel($a->month->year, $a->month->month) : '' }}</td><td>{{ $a->student?->name }}</td><td class="num">{{ $rm($a->total) }}</td>
                <td>@if ($a->paid)<span class="text-success">{{ __('Paid') }}</span>@else<span class="text-danger">{{ __('Unpaid') }}</span>@endif</td><td>{{ $a->paid ? \Carbon\Carbon::parse($a->paid)->format('d/m/Y') : '' }}</td></tr>
            @endforeach
          </tbody>
          <tfoot><tr><td colspan="2">{{ __('Total') }} ({{ $accounts->count() }})</td><td class="num">{{ $rm($accounts->sum('total')) }}</td><td colspan="2">{{ __('Paid') }} {{ $rm($accounts->whereNotNull('paid')->sum('total')) }} · {{ __('Outstanding') }} {{ $rm($accounts->whereNull('paid')->sum('total')) }}</td></tr></tfoot>
        </table>
        @break

      @case('income')
        <table class="table tb-rep mb-3 w-auto">
          <thead><tr><th>{{ __('Month') }}</th><th class="num">{{ __('Fees collected') }}</th><th class="num">{{ __('Extra income') }}</th><th class="num">{{ __('Total') }}</th></tr></thead>
          <tbody>@foreach ($months as $ymKey => $m)<tr><td>{{ \App\Support\BranchPerformance::label($ymKey) }}</td><td class="num">{{ $rm($m['collected']) }}</td><td class="num">{{ $rm($m['extra']) }}</td><td class="num">{{ $rm($m['income']) }}</td></tr>@endforeach</tbody>
        </table>
        <h6>{{ __('Extra earnings') }}</h6>
        <table class="table tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Title') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
          <tbody>@forelse ($extra as $e)<tr><td>{{ $ymLabel($e->year, $e->month) }}</td><td>{{ $e->title }}</td><td>{{ \Illuminate\Support\Str::limit($e->description, 60) }}</td><td class="num">{{ $rm($e->amount) }}</td></tr>@empty<tr><td colspan="4" class="text-secondary">{{ __('No extra earnings.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td colspan="3">{{ __('Total') }}</td><td class="num">{{ $rm($extra->sum('amount')) }}</td></tr></tfoot>
        </table>
        @break

      @case('expenses')
        <table class="table tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Category') }}</th><th>{{ __('Title') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
          <tbody>
            @foreach ($payments as $p)<tr><td>{{ $ymLabel($p->year, $p->month) }}</td><td>{{ $p->categoryLabel() }}</td><td>{{ $p->title }}</td><td class="num">{{ $rm($p->amount) }}</td></tr>@endforeach
            @foreach ($food as $fd)<tr><td>{{ $ymLabel($fd->year, $fd->month) }}</td><td>{{ __('Food purchase') }}</td><td>{{ $fd->item }}</td><td class="num">{{ $rm($fd->total) }}</td></tr>@endforeach
          </tbody>
          <tfoot><tr><td colspan="3">{{ __('Total') }}</td><td class="num">{{ $rm($payments->sum('amount') + $food->sum('total')) }}</td></tr></tfoot>
        </table>
        @break

      @case('lunch')
        <table class="table tb-rep mb-0 w-auto">
          <thead><tr><th>{{ __('Date') }}</th><th class="num">{{ __('Students') }}</th><th class="num">{{ __('Teachers') }}</th><th class="num">{{ __('Extra') }}</th><th class="num">{{ __('Sets') }}</th><th class="num">{{ __('Cost') }}</th></tr></thead>
          <tbody>@forelse ($days as $d)<tr><td><a href="{{ route('lunch.index', ['date' => $d->date->toDateString()]) }}">{{ $d->date->format('D d/m/Y') }}</a></td><td class="num">{{ count($d->student_ids) }}</td><td class="num">{{ count($d->teacher_ids) }}</td><td class="num">{{ $d->extra_sets }}</td><td class="num">{{ $d->sets() }}</td><td class="num">{{ $rm($d->total) }}</td></tr>@empty<tr><td colspan="6" class="text-secondary">{{ __('No lunch saved.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td>{{ __('Total') }}</td><td class="num">{{ $days->sum(fn ($d) => count($d->student_ids)) }}</td><td class="num">{{ $days->sum(fn ($d) => count($d->teacher_ids)) }}</td><td class="num">{{ $days->sum('extra_sets') }}</td><td class="num">{{ $days->sum(fn ($d) => $d->sets()) }}</td><td class="num">{{ $rm($days->sum('total')) }}</td></tr></tfoot>
        </table>
        @break

      @case('transport')
        <table class="table tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Category') }}</th><th>{{ __('Title') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
          <tbody>@forelse ($payments as $p)<tr><td>{{ $ymLabel($p->year, $p->month) }}</td><td>{{ $p->categoryLabel() }}</td><td>{{ $p->title }}</td><td class="num">{{ $rm($p->amount) }}</td></tr>@empty<tr><td colspan="4" class="text-secondary">{{ __('No transport expenses.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td colspan="3">{{ __('Total') }}</td><td class="num">{{ $rm($payments->sum('amount')) }}</td></tr></tfoot>
        </table>
        @break

      @case('payroll')
        <table class="table tb-rep mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Staff') }}</th><th class="num">{{ __('Basic') }}</th><th class="num">{{ __('Commission') }}</th><th class="num">{{ __('Gross') }}</th><th class="num">{{ __('Net pay') }}</th><th class="num">{{ __('Employer total') }}</th><th>{{ __('Status') }}</th></tr></thead>
          <tbody>@forelse ($salaries as $s)<tr><td>{{ $s->year_month }}</td><td>{{ $s->user?->name }}</td><td class="num">{{ $rm($s->basic) }}</td><td class="num">{{ $rm($s->commission) }}</td><td class="num">{{ $rm($s->gross_pay) }}</td><td class="num">{{ $rm($s->net_pay) }}</td><td class="num">{{ $rm($s->employer_total_paid) }}</td>
            <td><a href="{{ route('salary.pay', $s) }}">@if ($s->paid_at)<span class="text-success">{{ __('Paid') }}</span>@else<span class="text-danger">{{ __('Not paid') }}</span>@endif</a></td></tr>@empty<tr><td colspan="8" class="text-secondary">{{ __('No salaries.') }}</td></tr>@endforelse</tbody>
          <tfoot><tr><td colspan="2">{{ __('Total') }}</td><td class="num">{{ $rm($salaries->sum('basic')) }}</td><td class="num">{{ $rm($salaries->sum('commission')) }}</td><td class="num">{{ $rm($salaries->sum('gross_pay')) }}</td><td class="num">{{ $rm($salaries->sum('net_pay')) }}</td><td class="num">{{ $rm($salaries->sum('employer_total_paid')) }}</td><td></td></tr></tfoot>
        </table>
        @break
    @endswitch
    </div>
  </div>
</div>
@endsection
