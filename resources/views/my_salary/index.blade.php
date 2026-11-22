@extends('layouts.app')

@section('title', __('My Salary'))

@section('body')
@php $latest = $salaries->first(); @endphp
<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-body p-4">
        <p class="text-sm text-secondary mb-1">{{ __('Latest net pay') }}</p>
        @if ($latest)
          <h3 class="font-weight-bolder mb-0">RM {{ number_format((float) $latest->net_pay, 2) }}</h3>
          <p class="text-sm text-secondary mb-3">{{ __('Pay month') }} {{ $latest->year_month }} · {{ __('Paid on') }} {{ $latest->payment_date }}</p>
          <a href="{{ route('my_salary.show', $latest) }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-file-invoice-dollar me-1"></i>{{ __('View payslip') }}</a>
        @else
          <p class="text-sm text-secondary mb-0">{{ __('No payslips yet.') }}</p>
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header pb-0"><h6 class="mb-0">{{ __('My payslips') }}</h6></div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead>
              <tr>
                <th>{{ __('Pay month') }}</th>
                <th>{{ __('Paid on') }}</th>
                <th class="text-end">{{ __('Gross pay') }}</th>
                <th class="text-end">{{ __('Deductions') }}</th>
                <th class="text-end">{{ __('Net pay') }}</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              @forelse ($salaries as $s)
                <tr>
                  <td class="text-sm">{{ $s->year_month }}</td>
                  <td class="text-sm">{{ $s->payment_date }}</td>
                  <td class="text-sm text-end">{{ number_format((float) $s->gross_pay, 2) }}</td>
                  <td class="text-sm text-end">{{ number_format((float) $s->total_deduction, 2) }}</td>
                  <td class="text-sm text-end font-weight-bold">{{ number_format((float) $s->net_pay, 2) }}</td>
                  <td class="text-end"><a href="{{ route('my_salary.show', $s) }}" class="text-sm">{{ __('View') }}</a></td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-sm text-secondary">{{ __('No payslips yet.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
