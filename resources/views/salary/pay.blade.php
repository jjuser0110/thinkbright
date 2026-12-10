@extends('layouts.app')

@section('title', __('Pay salary'))

@section('body')
<x-page-header :title="__('Pay salary')" :subtitle="($salary->user?->name).' · '.$salary->year_month" :back="route('salary.run', ['month' => sprintf('%04d-%02d', $salary->year, $salary->month)])" />
<div class="card">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <h6 class="tb-card-title">{{ $salary->user?->name }} · {{ $salary->year_month }}</h6>
  </div>
  <div class="card-body">
    <div class="row text-sm mb-3">
      <div class="col-md-3"><span class="text-secondary">{{ __('Net pay') }}</span><br><strong>RM {{ number_format((float) $salary->net_pay, 2) }}</strong></div>
      <div class="col-md-3"><span class="text-secondary">{{ __('Employer total paid') }}</span><br><strong>RM {{ number_format(\App\Support\Payroll::cost($salary), 2) }}</strong></div>
      <div class="col-md-3"><span class="text-secondary">{{ __('Status') }}</span><br>
        @if ($salary->isPaid())<x-status tone="success" :label="__('Paid').' '.$salary->paid_at->format('d/m/Y')" />
        @else<x-status tone="warning" :label="__('Not paid')" />@endif
      </div>
    </div>

    @if ($salary->isPaid())
      <ul class="text-sm">
        <li>{{ __('Payslip: visible to the teacher under My Payslips.') }}</li>
        <li>{{ __('Expense') }}: {{ $expense?->title ?? '—' }} (RM {{ number_format((float) ($expense?->amount ?? 0), 2) }})</li>
        <li>{{ __('Bank') }}: @if ($transaction)<a href="{{ route('bank_account.transaction', $transaction->bank_account_id) }}">{{ $transaction->bankAccount?->account_name }}</a> (RM {{ number_format((float) $transaction->amount, 2) }})@else{{ __('Not paid from a bank account') }}@endif</li>
      </ul>
      <form method="POST" action="{{ route('salary.mark_unpaid', $salary) }}" onsubmit="return confirm('{{ __('Mark as not paid? The expense and bank record will be removed.') }}')">
        @csrf
        <button class="btn btn-outline-danger btn-sm mb-0">{{ __('Undo: mark as not paid') }}</button>
      </form>
    @else
      <form method="POST" action="{{ route('salary.mark_paid', $salary) }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-3">
          <label class="form-label" for="paid_date">{{ __('Paid on') }}</label>
          <input type="date" class="form-control" id="paid_date" name="paid_date" value="{{ old('paid_date', $salary->payment_date ?: now()->toDateString()) }}" required>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="bank_account_id">{{ __('Paid from bank account') }}</label>
          <select class="form-select" id="bank_account_id" name="bank_account_id">
            <option value="">{{ __('Not from a bank account (cash)') }}</option>
            @foreach ($accounts as $a)
              <option value="{{ $a->id }}">{{ $a->bank?->name }} {{ $a->account_name }} {{ $a->account_no }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <button class="btn bg-gradient-primary mb-0">{{ __('Mark as paid') }}</button>
        </div>
      </form>
    @endif
  </div>
</div>
@endsection
