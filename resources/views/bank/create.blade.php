@extends('layouts.app')

@section('title', isset($bank) ? __('Edit Bank') : __('Add Bank'))

@section('body')
<x-page-header :title="isset($bank) ? __('Edit Bank') : __('Add Bank')" :subtitle="__('Bank names used for bank accounts and teacher salaries.')" />
<form enctype="multipart/form-data" @if (isset($bank)) method="post" action="{{ route('bank.update', $bank) }}" @else method="post" action="{{ route('bank.store') }}" @endif>
  @csrf
  <x-form-layout :title="__('Bank')" icon="banks" :back="route('bank.index')" :summary="[__('Bank Name') => 'name']">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label tb-required" for="name">{{ __('Bank Name') }}</label>
        <input type="text" class="form-control" id="name" name="name" placeholder="{{ __('Bank Name') }}" @if(isset($bank)) value="{{$bank->name}}" @endif required autocomplete="off">
      </div>
    </div>
  </x-form-layout>
</form>
@endsection
