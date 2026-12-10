@extends('layouts.app')

@section('title', __('Add Account Month'))

@section('body')
<x-page-header :title="__('Add Account Month')" :back="route('account_month.index')" />
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<div>
  <div class="card">
    <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Add Account Month') }}</h6></div>
      <div class="card-body p-3">
        <div class="row">
              
            <form enctype="multipart/form-data" method="post" action="{{ route('account_month.store') }}">
              @csrf
              <div class="form-group row">
                @include('branch._field', ['class' => 'col-sm-6 margin_top'])
                <div class="col-sm-6 margin_top">
                <label for="month">Account Month</label>
                <input type="month" class="form-control" id="month" name="month" >
                </div>
              </div>
              <div class="form-group row">
                <div class="col-sm-6 margin_top">
                <label for="month">Duplicate From</label>
                  <select name="duplicate_from" class="form-control">
                    <option value=""></option>
                    @foreach($account_month as $a)
                    <option value="{{$a->id}}">{{$a->month}}/{{$a->year}}{{ \App\Support\BranchContext::viewingAll() ? ' ('.$a->branch?->name.')' : '' }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
              <div class="form-group row">
                <div class="col-sm-12 margin_top">
                  <button type="submit" class="btn bg-gradient-primary mb-0 float-right ms-2">{{ __('Save') }}</button>
                  <a class="btn btn-outline-secondary mb-0 float-right" href="{{ route('account_month.index') }}">{{ __('Back') }}</a>
                </div>
              </div>
            </form>
        </div>
      </div>
    </div>
</div>

@endsection