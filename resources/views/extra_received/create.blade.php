@extends('layouts.app')

@section('title', __('Other income'))

@section('body')
@php($r = $extra_received ?? $copy)
<x-page-header :title="$extra_received ? __('Edit income') : __('Add income')" :back="route('extra_received.index')" />
<div class="card">
  <div class="card-header pb-0"><h6 class="tb-card-title">{{ $extra_received ? __('Edit income') : __('Add income') }}</h6>
    <p class="tb-help mb-0">{{ __('Money received besides school fees, e.g. room rent. It counts in the month you received it.') }}</p>
  </div>
  <div class="card-body">
    <form method="POST" action="{{ $extra_received ? route('extra_received.update', $extra_received) : route('extra_received.store') }}" class="row g-3">
      @csrf
      @include('branch._field', ['record' => $extra_received, 'class' => 'col-sm-6'])
      <div class="col-sm-4">
        <label class="form-label" for="received_date">{{ __('Date received') }}</label>
        <input type="date" class="form-control @error('received_date') is-invalid @enderror" id="received_date" name="received_date" value="{{ old('received_date', $extra_received?->received_date?->toDateString() ?? now()->toDateString()) }}" required>
      </div>
      <div class="col-sm-4">
        <label class="form-label" for="category">{{ __('Type') }}</label>
        <input type="text" class="form-control" id="category" name="category" maxlength="60" list="income-types" value="{{ old('category', $r->category ?? '') }}" placeholder="{{ __('e.g. Room rental') }}">
        <datalist id="income-types">@foreach (\App\Models\ExtraReceived::types() as $t)<option value="{{ $t }}">@endforeach</datalist>
        <div class="form-text">{{ __('Pick one or type a new type, e.g. Book sales.') }}</div>
      </div>
      <div class="col-sm-4">
        <label class="form-label" for="payer">{{ __('Received from') }}</label>
        <input type="text" class="form-control" id="payer" name="payer" maxlength="120" value="{{ old('payer', $r->payer ?? '') }}" placeholder="{{ __('e.g. Mr Tan') }}">
      </div>
      <div class="col-sm-8">
        <label class="form-label" for="title">{{ __('What for') }}</label>
        <input type="text" class="form-control @error('title') is-invalid @enderror" id="title" name="title" maxlength="190" value="{{ old('title', $r->title ?? '') }}" placeholder="{{ __('e.g. Room 2 rent') }}" required>
      </div>
      <div class="col-sm-4">
        <label class="form-label" for="amount">{{ __('Amount') }} (RM)</label>
        <input type="number" step="0.01" min="0" class="form-control @error('amount') is-invalid @enderror" id="amount" name="amount" value="{{ old('amount', $r->amount ?? '') }}" required>
      </div>
      <div class="col-sm-4">
        <label class="form-label" for="covers_from">{{ __('Covers from month') }}</label>
        <input type="month" class="form-control" id="covers_from" name="covers_from" value="{{ old('covers_from', $r->covers_from ?? '') }}">
      </div>
      <div class="col-sm-4">
        <label class="form-label" for="covers_to">{{ __('to month') }}</label>
        <input type="month" class="form-control @error('covers_to') is-invalid @enderror" id="covers_to" name="covers_to" value="{{ old('covers_to', $r->covers_to ?? '') }}">
        @error('covers_to')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-sm-4 form-text align-self-end">{{ __('For rent paid for 2-3 months at once. Leave empty for a one-off.') }}</div>
      <div class="col-sm-6">
        <label class="form-label" for="bank_account_id">{{ __('Paid into') }}</label>
        <select class="form-select" id="bank_account_id" name="bank_account_id">
          @foreach ($accounts as $acc)
            <option value="{{ $acc->id }}" @selected((string) old('bank_account_id', $r->bank_account_id ?? '') === (string) $acc->id)>{{ trim(($acc->bank?->name ?? '').' '.$acc->account_name) }}{{ $acc->account_no ? ' ('.$acc->account_no.')' : '' }}</option>
          @endforeach
          <option value="" @selected($r && (string) ($r->bank_account_id ?? '') === '')>{{ __('Cash (not into a bank account)') }}</option>
        </select>
      </div>
      <div class="col-sm-6">
        <label class="form-label" for="description">{{ __('Note') }}</label>
        <input type="text" class="form-control" id="description" name="description" maxlength="1000" value="{{ old('description', $r->description ?? '') }}">
      </div>
      <div class="col-12">
        <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
        <a class="btn btn-outline-secondary mb-0 ms-2" href="{{ route('extra_received.index') }}">{{ __('Back') }}</a>
      </div>
    </form>
  </div>
</div>
@endsection
