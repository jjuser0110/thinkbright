@extends('layouts.app')

@section('title', __('Add/Edit Bank Account'))

@section('body')
<x-page-header :title="__('Add/Edit Bank Account')" :back="route('bank_account.index')" />
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<div>
  <div class="card">
    <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Add/Edit Bank Account') }}</h6></div>
      <div class="card-body p-3">
        <div class="row">

            <form enctype="multipart/form-data" @if (isset($bankAccount)) method="post" action="{{ route('bank_account.update', $bankAccount) }}" @else method="post" action="{{ route('bank_account.store') }}" @endif>
              @csrf
              <div class="form-group row">
                @include('branch._field', ['record' => $bankAccount ?? null, 'class' => 'col-sm-6 margin_top'])
                <div class="col-sm-6 margin_top">
                    <label for="bank_id">Bank</label>
                    <select name="bank_id" class="form-control" required>
                        <option value="">-- Select Bank --</option>
                        @foreach($banks as $bank)
                            <option value="{{ $bank->id }}" {{ isset($bankAccount) && $bankAccount->bank_id == $bank->id ? 'selected' : '' }}>{{ $bank->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 margin_top">
                    <label for="account_name">Account Name</label>
                    <input type="text" class="form-control" id="account_name" name="account_name" placeholder="Account Name...." @if(isset($bankAccount)) value="{{ $bankAccount->account_name }}" @endif required autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                    <label for="account_no">Account Number</label>
                    <input type="number" class="form-control" id="account_no" name="account_no" placeholder="Account Number...." @if(isset($bankAccount)) value="{{ $bankAccount->account_no }}" @endif required autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                    <label for="capital">Capital</label>
                    <input type="number" class="form-control" id="capital" name="capital" placeholder="Capital...." @if(isset($bankAccount)) value="{{ $bankAccount->capital }}" readonly @endif required autocomplete="off">
                </div>
              </div>
              <div class="form-group row">
                <div class="col-sm-12 margin_top">
                  <button type="submit" class="btn bg-gradient-primary mb-0 float-right ms-2">{{ __('Save') }}</button>
                  <a class="btn btn-outline-secondary mb-0 float-right" href="{{ route('bank_account.index') }}">{{ __('Back') }}</a>
                </div>
              </div>
            </form>
        </div>
      </div>
    </div>
</div>

@endsection
