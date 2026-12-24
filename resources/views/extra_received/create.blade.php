@extends('layouts.app')

@section('title', __('Other income'))

@section('body')
@php($r = $extra_received ?? $copy)
<x-page-header :title="$extra_received ? __('Edit income') : __('Add income')" :subtitle="__('Money received besides school fees, e.g. room rent. It counts in the month you received it.')" />
    <form method="POST" action="{{ $extra_received ? route('extra_received.update', $extra_received) : route('extra_received.store') }}">
      @csrf
      <x-form-layout :title="__('Income')" icon="income" :back="route('extra_received.index')"
        :summary="(auth()->user()->isSuperadmin() ? [__('Branch') => 'branch_id'] : []) + [__('Date received') => 'received_date', __('Type') => 'category', __('Received from') => 'payer', __('What for') => 'title', __('Amount') => 'amount', __('Paid into') => 'bank_account_id']">
      <div class="row g-3">
      @include('branch._field', ['record' => $extra_received, 'class' => 'col-md-12', 'default' => $copy?->branch_id])
      <div class="col-md-4">
        <label class="form-label" for="received_date">{{ __('Date received') }}</label>
        <input type="date" class="form-control @error('received_date') is-invalid @enderror" id="received_date" name="received_date" value="{{ old('received_date', $extra_received?->received_date?->toDateString() ?? now()->toDateString()) }}" required>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="category">{{ __('Type') }}</label>
        <input type="text" class="form-control" id="category" name="category" maxlength="60" value="{{ old('category', $r->category ?? '') }}" placeholder="{{ __('e.g. Room rental') }}">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="amount">{{ __('Amount') }} (RM)</label>
        <input type="number" step="0.01" min="0" class="form-control @error('amount') is-invalid @enderror" id="amount" name="amount" value="{{ old('amount', $r->amount ?? '') }}" required>
      </div>
      <div class="col-md-8">
        <label class="form-label" for="title">{{ __('What for') }}</label>
        <input type="text" class="form-control @error('title') is-invalid @enderror" id="title" name="title" maxlength="190" value="{{ old('title', $r->title ?? '') }}" placeholder="{{ __('e.g. Room 2 rent') }}" required>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="payer">{{ __('Received from') }}</label>
        <input type="text" class="form-control" id="payer" name="payer" maxlength="120" value="{{ old('payer', $r->payer ?? '') }}" placeholder="{{ __('e.g. Mr Tan') }}">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="covers_from">{{ __('Covers from month') }}</label>
        <input type="month" class="form-control" id="covers_from" name="covers_from" value="{{ old('covers_from', $r->covers_from ?? '') }}">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="covers_to">{{ __('to month') }}</label>
        <input type="month" class="form-control @error('covers_to') is-invalid @enderror" id="covers_to" name="covers_to" value="{{ old('covers_to', $r->covers_to ?? '') }}">
        @error('covers_to')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-md-4">
        <label class="form-label" for="bank_account_id">{{ __('Paid into') }}</label>
        <select class="form-select @error('bank_account_id') is-invalid @enderror" id="bank_account_id" name="bank_account_id">
          @foreach ($accounts as $acc)
            <option value="{{ $acc->id }}" @selected((string) old('bank_account_id', $r->bank_account_id ?? '') === (string) $acc->id) data-branch="{{ $acc->branch_id }}">{{ trim(($acc->bank?->name ?? '').' '.$acc->account_name) }}{{ $acc->account_no ? ' ('.$acc->account_no.')' : '' }}</option>
          @endforeach
          <option value="" @selected($r && (string) ($r->bank_account_id ?? '') === '')>{{ __('Cash (not into a bank account)') }}</option>
        </select>
        @error('bank_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-12 form-text mt-1">{{ __('For rent paid for 2-3 months at once. Leave empty for a one-off.') }}</div>
      <div class="col-12">
        <label class="form-label" for="description">{{ __('Note') }}</label>
        <input type="text" class="form-control" id="description" name="description" maxlength="1000" value="{{ old('description', $r->description ?? '') }}">
      </div>
      </div>
      </x-form-layout>
    </form>
@push('scripts')
<script>
  // Only the bank accounts of the branch picked above (admins have no picker: the list is their branch's already).
  $(function () {
    var branch = document.querySelector('select#branch_id'), bank = document.getElementById('bank_account_id');
    if (!branch) return;
    var all = Array.prototype.slice.call(bank.options);
    function apply() {
      var keep = bank.value;
      bank.innerHTML = '';
      all.forEach(function (o) { if (!o.dataset.branch || o.dataset.branch === branch.value) bank.appendChild(o); });
      bank.value = keep;
      if (bank.selectedIndex < 0) bank.selectedIndex = 0;
      bank.dispatchEvent(new Event('change', { bubbles: true }));
    }
    $(branch).on('change', apply);
    apply();
  });
</script>
@endpush
@endsection
