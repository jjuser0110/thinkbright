@extends('layouts.app')

@section('body')
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<div>
  <div class="card">
    <div class="card-header pb-0"><h6 class="mb-0">{{ __('Add/Edit Extra Received') }}</h6></div>
      <div class="card-body p-3">
        <div class="row">
              
            <form enctype="multipart/form-data" @if (isset($extra_received)) method="post" action="{{ route('extra_received.update',$extra_received) }}" @else method="post" action="{{ route('extra_received.store') }}" @endif>
              @csrf
              <div class="form-group row">
                @include('branch._field', ['record' => $extra_received ?? null, 'class' => 'col-sm-6 margin_top'])
                <div class="col-sm-6 margin_top">
                <label for="name">Month</label>
                <input type="month" class="form-control" id="month_year" name="month_year"  @if(isset($extra_received)) value="{{$extra_received->month_year}}" @endif autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                <label for="name">Title</label>
                <input type="text" class="form-control" id="title" name="title"  @if(isset($extra_received)) value="{{$extra_received->title}}" @endif autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                <label for="name">Description</label>
                <textarea class="form-control" id="description" name="description"  autocomplete="off" rows="5">{{$extra_received->description??''}}</textarea>
                </div>
                <div class="col-sm-6 margin_top">
                <label for="name">Amount</label>
                <input type="number" class="form-control" id="amount" name="amount" step="0.01"  @if(isset($extra_received)) value="{{$extra_received->amount}}" @endif autocomplete="off">
                </div>
              </div>
              <div class="form-group row">
                <div class="col-sm-12 margin_top">
                  <button type="submit" class="btn bg-gradient-primary mb-0 float-right ms-2">{{ __('Save') }}</button>
                  <a class="btn btn-outline-secondary mb-0 float-right" href="{{ route('extra_received.index') }}">{{ __('Back') }}</a>
                </div>
              </div>
            </form>
        </div>
      </div>
    </div>
</div>

@endsection