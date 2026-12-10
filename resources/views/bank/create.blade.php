@extends('layouts.app')

@section('title', isset($bank) ? __('Edit Bank') : __('Add Bank'))

@section('body')
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<x-page-header :title="isset($bank) ? __('Edit Bank') : __('Add Bank')" :back="route('bank.index')" />
<div>
  <div class="card">
      <div class="card-body p-3">
        <div class="row">

            <form enctype="multipart/form-data" @if (isset($bank)) method="post" action="{{ route('bank.update', $bank) }}" @else method="post" action="{{ route('bank.store') }}" @endif>
              @csrf
              <div class="form-group row">
                <div class="col-sm-6 margin_top">
                <label class="form-label tb-required" for="name">{{ __('Bank Name') }}</label>
                <input type="text" class="form-control" id="name" name="name" placeholder="{{ __('Bank Name') }}" @if(isset($bank)) value="{{$bank->name}}" @endif required autocomplete="off">
                </div>
              </div>
              <div class="form-group row">
                <div class="col-sm-12 margin_top">
                  <button type="submit" class="btn bg-gradient-primary mb-0 float-right ms-2">{{ __('Save') }}</button>
                  <a class="btn btn-outline-secondary mb-0 float-right" href="{{ route('bank.index') }}">{{ __('Back') }}</a>
                </div>
              </div>
            </form>
        </div>
      </div>
    </div>
</div>

@endsection
