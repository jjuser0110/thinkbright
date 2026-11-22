@extends('layouts.app')

@section('title', __('Payslip').' · '.$salary->year_month)

@section('body')
@php
  $u = $salary->user;
  $m = fn ($v) => number_format((float) $v, 2);
  $sections = [
    __('Earnings') => [
      __('Basic') => $salary->basic, __('Overtime') => $salary->overtime,
      __('Commission') => $salary->commission, __('Allowances') => $salary->allowances,
    ],
    __('Deductions') => [
      __('EPF') => $salary->epf, __('SOCSO') => $salary->socso, __('EIS') => $salary->employee_s_p,
      __('Advance') => $salary->advance, __('Income tax (PCB)') => $salary->income_tax,
    ],
    __('Additions') => [
      __('Reimbursement') => $salary->reimbursement, __('Extra') => $salary->extra,
    ],
    __('Employer contributions') => [
      __('EPF') => $salary->employer_epf, __('SOCSO') => $salary->employer_socso, __('EIS') => $salary->employer_s_p,
    ],
  ];
  $totals = [
    __('Earnings') => $salary->gross_pay, __('Deductions') => $salary->total_deduction,
    __('Additions') => $salary->total_additions, __('Employer contributions') => $salary->total_contribution,
  ];
@endphp

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
  <a href="{{ auth()->user()->isAdmin() ? route('salary.index') : route('my_salary.index') }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-arrow-left me-1"></i>{{ __('Back') }}</a>
  <button type="button" class="btn btn-sm bg-gradient-primary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
</div>

<div class="card tb-payslip" style="max-width:820px">
  <div class="card-body p-4 p-md-5">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
      <div>
        <img src="{{ asset('logo.png') }}" alt="Think Bright" style="max-height:56px" class="mb-2">
        <h4 class="font-weight-bolder mb-0">{{ __('Payslip') }}</h4>
      </div>
      <div class="text-end text-sm">
        <div><span class="text-secondary">{{ __('Pay month') }}:</span> <strong>{{ $salary->year_month }}</strong></div>
        <div><span class="text-secondary">{{ __('Paid on') }}:</span> <strong>{{ $salary->payment_date }}</strong></div>
      </div>
    </div>

    <div class="row text-sm mb-4">
      <div class="col-sm-6">
        <div class="text-secondary">{{ __('Name') }}</div><div class="font-weight-bold">{{ $u?->name }}</div>
        @if ($u?->ic)<div class="text-secondary mt-2">{{ __('IC') }}</div><div>{{ $u->ic }}</div>@endif
      </div>
      <div class="col-sm-6 text-sm-end">
        @if ($u?->bank)<div class="text-secondary">{{ __('Bank') }}</div><div>{{ $u->bank->name }} {{ $u->bank_account }}</div>@endif
      </div>
    </div>

    <div class="row g-4">
      @foreach ($sections as $title => $lines)
        <div class="col-md-6">
          <table class="table table-sm mb-0">
            <thead><tr><th class="ps-0">{{ $title }}</th><th class="text-end pe-0">RM</th></tr></thead>
            <tbody>
              @foreach ($lines as $label => $value)
                @continue((float) $value == 0)
                <tr><td class="ps-0 text-sm">{{ $label }}</td><td class="text-end pe-0 text-sm">{{ $m($value) }}</td></tr>
              @endforeach
              <tr><td class="ps-0 text-sm font-weight-bold">{{ __('Total') }}</td><td class="text-end pe-0 text-sm font-weight-bold">{{ $m($totals[$title]) }}</td></tr>
            </tbody>
          </table>
        </div>
      @endforeach
    </div>

    <div class="d-flex justify-content-between align-items-center mt-4 p-3 border-radius-lg tb-netpay">
      <span class="font-weight-bold">{{ __('Net pay') }}</span>
      <span class="h4 font-weight-bolder mb-0">RM {{ $m($salary->net_pay) }}</span>
    </div>

    @if ($salary->remarks)
      <p class="text-sm text-secondary mt-3 mb-0"><strong>{{ __('Remarks') }}:</strong> {{ $salary->remarks }}</p>
    @endif
  </div>
</div>
@endsection
