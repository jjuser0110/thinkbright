@extends('layouts.app')

@section('body')
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<h4 class="font-weight-bolder mb-0">Add/Edit Payment</h4>
<div class="row margin_top">
    <div class="card">
      <div class="card-body p-3">
        <div class="row">
              
            <form enctype="multipart/form-data" @if (isset($payment)) method="post" action="{{ route('payment.update',$payment) }}" @else method="post" action="{{ route('payment.store') }}" @endif>
              @csrf
              <div class="form-group row">
                @include('branch._field', ['record' => $payment ?? null, 'class' => 'col-sm-6 margin_top'])
                <div class="col-sm-6 margin_top">
                <label for="name">Month</label>
                <input type="month" class="form-control" id="month_year" name="month_year"  @if(isset($payment)) value="{{$payment->month_year}}" @endif autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                <label for="name">Title</label>
                <input type="text" class="form-control" id="title" name="title"  @if(isset($payment)) value="{{$payment->title}}" @endif autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                <label for="name">Description</label>
                <textarea class="form-control" id="description" name="description"  autocomplete="off" rows="5">{{$payment->description??''}}</textarea>
                </div>
                <div class="col-sm-6 margin_top">
                <label for="name">Amount</label>
                <input type="number" class="form-control" id="amount" name="amount"  step="0.01"  @if(isset($payment)) value="{{$payment->amount}}" @endif autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                <label for="category">{{ __('Category') }}</label>
                <select class="form-select" id="category" name="category">
                  @foreach (\App\Models\Payment::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" @selected(old('category', $payment->category ?? 'other') === $key)>{{ __($label) }}</option>
                  @endforeach
                </select>
                </div>
                @if (isset($payment) && $payment->source_type)
                  <div class="col-sm-6 margin_top">
                    <p class="text-sm text-secondary mt-4 mb-0">{{ __('Created automatically (salary or lunch). Change the amount and bank account there.') }}</p>
                  </div>
                @else
                  @php $bankTx = isset($payment) ? \App\Support\BankLedger::for($payment) : null; @endphp
                  <div class="col-sm-6 margin_top">
                  <label for="bank_account_id">{{ __('Paid from bank account') }}</label>
                  <select class="form-select" id="bank_account_id" name="bank_account_id">
                    <option value="">{{ __('Not from a bank account (cash)') }}</option>
                    @foreach (\App\Models\BankAccount::with('bank')->orderBy('account_name')->get() as $acc)
                      <option value="{{ $acc->id }}" @selected((string) old('bank_account_id', $bankTx?->bank_account_id) === (string) $acc->id)>{{ $acc->bank?->name }} {{ $acc->account_name }} {{ $acc->account_no }}</option>
                    @endforeach
                  </select>
                  </div>
                  <div class="col-sm-6 margin_top">
                  <label for="paid_date">{{ __('Paid on') }}</label>
                  <input type="date" class="form-control" id="paid_date" name="paid_date" value="{{ old('paid_date', $bankTx ? \Carbon\Carbon::parse($bankTx->date)->toDateString() : now()->toDateString()) }}">
                  </div>
                @endif
              </div>
              <div class="form-group row">
                <div class="col-sm-12 margin_top">
                  <button type="submit" class="btn btn-success mr-2 float-right">Submit</button>
                  <a class="btn btn-light float-right margin-right" onclick="window.location.href='{{ route('payment.index') }}'">Back</a>
                </div>
              </div>
            </form>
        </div>
      </div>
    </div>
</div>

@endsection