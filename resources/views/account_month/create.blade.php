@extends('layouts.app')

@section('title', __('Add Account Month'))

@section('body')
<x-page-header :title="__('Add Account Month')" :subtitle="__('Open a month to bill every student.')" />
            <form enctype="multipart/form-data" method="post" action="{{ route('account_month.store') }}">
              @csrf
              <x-form-layout :title="__('Account month')" icon="fees" :back="route('account_month.index')"
                :summary="(auth()->user()->isSuperadmin() ? [__('Branch') => 'branch_id'] : []) + [__('Account Month') => 'month', __('Duplicate From') => 'duplicate_from']">
              <div class="row g-3">
                @include('branch._field', ['class' => 'col-md-6'])
                <div class="col-md-6">
                <label class="form-label tb-required" for="month">{{ __('Account Month') }}</label>
                <input type="month" class="form-control" id="month" name="month" value="{{ old('month') }}" required>
                </div>
                <div class="col-md-6">
                <label class="form-label" for="duplicate_from">{{ __('Duplicate From') }}</label>
                  <select name="duplicate_from" id="duplicate_from" class="form-control">
                    <option value=""></option>
                    @foreach($account_month as $a)
                    <option value="{{$a->id}}">{{$a->month}}/{{$a->year}}{{ \App\Support\BranchContext::viewingAll() ? ' ('.$a->branch?->name.')' : '' }}</option>
                    @endforeach
                  </select>
                </div>
              </div>
              </x-form-layout>
            </form>

@endsection