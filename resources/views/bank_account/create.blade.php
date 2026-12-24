@extends('layouts.app')

@section('title', __('Add/Edit Bank Account'))

@section('body')
<x-page-header :title="__('Add/Edit Bank Account')" :subtitle="__('Each account\'s balance, from its money in and out.')" />
<form enctype="multipart/form-data" @if (isset($bankAccount)) method="post" action="{{ route('bank_account.update', $bankAccount) }}" @else method="post" action="{{ route('bank_account.store') }}" @endif>
  @csrf
  <x-form-layout :title="__('Bank account')" icon="bank_account" :back="route('bank_account.index')"
    :summary="[__('Bank') => 'bank_id', __('Account Name') => 'account_name', __('Account Number') => 'account_no', __('Capital') => 'capital']">
    <div class="row g-3">
      @include('branch._field', ['record' => $bankAccount ?? null, 'class' => 'col-md-6'])
      <div class="col-md-6">
        <label class="form-label" for="bank_id">{{ __('Bank') }}</label>
        <select name="bank_id" id="bank_id" class="form-control" required>
          <option value="">{{ __('-- Select Bank --') }}</option>
          @foreach($banks as $bank)
            <option value="{{ $bank->id }}" {{ isset($bankAccount) && $bankAccount->bank_id == $bank->id ? 'selected' : '' }}>{{ $bank->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="account_name">{{ __('Account Name') }}</label>
        <input type="text" class="form-control" id="account_name" name="account_name" placeholder="{{ __('Account Name') }}" @if(isset($bankAccount)) value="{{ $bankAccount->account_name }}" @endif required autocomplete="off">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="account_no">{{ __('Account Number') }}</label>
        <input type="number" class="form-control" id="account_no" name="account_no" placeholder="{{ __('Account Number') }}" @if(isset($bankAccount)) value="{{ $bankAccount->account_no }}" @endif required autocomplete="off">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="capital">{{ __('Capital') }}</label>
        <input type="number" step="0.01" class="form-control" id="capital" name="capital" placeholder="{{ __('Capital') }}" @if(isset($bankAccount)) value="{{ $bankAccount->capital }}" readonly @endif required autocomplete="off">
      </div>
    </div>
  </x-form-layout>
</form>
@endsection
