@extends('layouts.app')

@section('title', $item->exists ? __('Edit monthly bill') : __('Add monthly bill'))

@section('body')
<x-page-header :title="$item->exists ? __('Edit monthly bill') : __('Add monthly bill')" :subtitle="__('Bills you pay every month, like rent, internet or driver pay.')" />
    <form method="POST" action="{{ $item->exists ? route('recurring_expense.update', $item) : route('recurring_expense.store') }}">
      @csrf
      <x-form-layout :title="__('Monthly bill')" icon="fa-file-invoice" :back="route('recurring_expense.index')"
        :summary="[__('What') => 'title', __('Category') => 'category', __('Usual amount') => 'amount', __('Paid from') => 'bank_account_id', __('How often') => 'every_months', __('Starts') => 'start_ym', __('Active') => 'is_active']">
      <div class="row g-3">
      @include('branch._field', ['record' => $item, 'class' => 'col-md-12'])
      <div class="col-md-6"><label class="form-label" for="title">{{ __('What') }}</label>
        <input class="form-control" id="title" name="title" required maxlength="255" value="{{ old('title', $item->title) }}" placeholder="{{ __('e.g. Shop rent, Driver Ali, Unifi internet') }}"></div>
      <div class="col-md-3"><label class="form-label" for="category">{{ __('Category') }}</label>
        <select class="form-select" id="category" name="category">
          @foreach (\App\Models\Payment::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected(old('category', $item->category) === $k)>{{ __($label) }}</option>@endforeach
        </select></div>
      <div class="col-md-3"><label class="form-label" for="amount">{{ __('Usual amount') }} (RM)</label>
        <input type="number" step="0.01" min="0" class="form-control" id="amount" name="amount" value="{{ old('amount', $item->amount) }}">
        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="amount_varies" name="amount_varies" value="1" @checked(old('amount_varies', $item->amount_varies))>
          <label class="form-check-label text-sm" for="amount_varies">{{ __('Changes each time (type the bill amount when paying)') }}</label></div></div>
      <div class="col-md-4"><label class="form-label" for="bank_account_id">{{ __('Paid from') }}</label>
        <select class="form-select" id="bank_account_id" name="bank_account_id">
          <option value="">{{ __('Cash') }}</option>
          @foreach (\App\Models\BankAccount::with('bank')->orderBy('account_name')->get() as $acc)
            <option value="{{ $acc->id }}" @selected((string) old('bank_account_id', $item->bank_account_id) === (string) $acc->id)>{{ $acc->bank?->name }} {{ $acc->account_name }}</option>
          @endforeach
        </select></div>
      <div class="col-md-4"><label class="form-label" for="every_months">{{ __('How often') }}</label>
        <select class="form-select" id="every_months" name="every_months">
          @foreach (\App\Models\RecurringExpense::EVERY as $n => $label)<option value="{{ $n }}" @selected((int) old('every_months', $item->every_months) === $n)>{{ __($label) }}</option>@endforeach
        </select></div>
      <div class="col-md-4"><label class="form-label" for="day">{{ __('Usual day of the month') }}</label>
        <input type="number" min="1" max="31" class="form-control" id="day" name="day" required value="{{ old('day', $item->day) }}"></div>
      <div class="col-md-4"><label class="form-label" for="start_ym">{{ __('Starts') }}</label>
        <input type="month" class="form-control" id="start_ym" name="start_ym" required value="{{ old('start_ym', $item->start_ym) }}"></div>
      <div class="col-md-4"><label class="form-label" for="end_ym">{{ __('Ends (optional)') }}</label>
        <input type="month" class="form-control" id="end_ym" name="end_ym" value="{{ old('end_ym', $item->end_ym) }}"></div>
      <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active', $item->is_active))>
        <label class="form-check-label" for="is_active">{{ __('Active (untick to pause)') }}</label></div></div>
      <div class="col-12"><label class="form-label" for="description">{{ __('Note') }}</label>
        <textarea class="form-control" id="description" name="description" rows="2">{{ old('description', $item->description) }}</textarea></div>
      </div>
      </x-form-layout>
    </form>
@endsection
