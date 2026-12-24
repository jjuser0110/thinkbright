@extends('layouts.app')

@section('title', __('Add/Edit Payment'))

@section('body')
<x-page-header :title="__('Add/Edit Payment')" :subtitle="__('Monthly bills, lunch, transport and other branch spending.')" />
            <form enctype="multipart/form-data" @if (isset($payment)) method="post" action="{{ route('payment.update',$payment) }}" @else method="post" action="{{ route('payment.store') }}" @endif>
              @csrf
              <x-form-layout :title="__('Expense')" icon="expenses" :back="route('payment.index')"
                :summary="[__('Month') => 'month_year', __('Title') => 'title', __('Amount') => 'amount', __('Category') => 'category', __('Paid from bank account') => 'bank_account_id', __('Paid on') => 'paid_date']">
              <div class="row g-3">
                @include('branch._field', ['record' => $payment ?? null, 'class' => 'col-sm-6'])
                <div class="col-sm-6 ">
                <label for="month_year">{{ __('Month') }}</label>
                <input type="month" class="form-control" id="month_year" name="month_year" value="{{ old('month_year', $payment->month_year ?? '') }}" autocomplete="off" required>
                </div>
                <div class="col-sm-6 ">
                <label for="title">{{ __('Title') }}</label>
                <input type="text" class="form-control" id="title" name="title" value="{{ old('title', $payment->title ?? '') }}" autocomplete="off" required>
                </div>
                <div class="col-sm-6 ">
                <label for="description">{{ __('Description') }}</label>
                <textarea class="form-control" id="description" name="description"  autocomplete="off" rows="5">{{ old('description', $payment->description ?? '') }}</textarea>
                </div>
                <div class="col-sm-6 ">
                <label for="amount">{{ __('Amount') }}</label>
                <input type="number" class="form-control" id="amount" name="amount" min="0" step="0.01" value="{{ old('amount', $payment->amount ?? '') }}" autocomplete="off" required>
                </div>
                <div class="col-sm-6 ">
                <label for="category">{{ __('Category') }}</label>
                <select class="form-select" id="category" name="category">
                  @foreach (\App\Models\Payment::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" @selected(old('category', $payment->category ?? 'other') === $key)>{{ __($label) }}</option>
                  @endforeach
                </select>
                </div>
                @if (isset($payment) && $payment->source_type)
                  <div class="col-sm-6 ">
                    <p class="text-sm text-secondary mt-4 mb-0">{{ __('Created automatically (salary or lunch). Change the amount and bank account there.') }}</p>
                  </div>
                @else
                  @php $bankTx = isset($payment) ? \App\Support\BankLedger::for($payment) : null; @endphp
                  <div class="col-sm-6 ">
                  <label for="bank_account_id">{{ __('Paid from bank account') }}</label>
                  <select class="form-select" id="bank_account_id" name="bank_account_id">
                    <option value="">{{ __('Not from a bank account (cash)') }}</option>
                    @foreach (\App\Models\BankAccount::with('bank')->orderBy('account_name')->get() as $acc)
                      <option value="{{ $acc->id }}" @selected((string) old('bank_account_id', $bankTx?->bank_account_id) === (string) $acc->id)>{{ $acc->bank?->name }} {{ $acc->account_name }} {{ $acc->account_no }}</option>
                    @endforeach
                  </select>
                  </div>
                  <div class="col-sm-6 ">
                  <label for="paid_date">{{ __('Paid on') }}</label>
                  <input type="date" class="form-control" id="paid_date" name="paid_date" value="{{ old('paid_date', $bankTx ? \Carbon\Carbon::parse($bankTx->date)->toDateString() : now()->toDateString()) }}">
                  </div>
                @endif
              </div>
              </x-form-layout>
            </form>

@endsection