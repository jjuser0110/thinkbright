@extends('layouts.app')

@section('body')
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<div>
  <div class="card">
    <div class="card-header pb-0"><h6 class="mb-0">{{ __('Add/Edit Bank') }}</h6></div>
      <div class="card-body p-3">
        <div class="row">

            <form enctype="multipart/form-data" @if (isset($bank)) method="post" action="{{ route('bank.update', $bank) }}" @else method="post" action="{{ route('bank.store') }}" @endif>
              @csrf
              <div class="form-group row">
                <div class="col-sm-6 margin_top">
                <label for="name">Bank Name</label>
                <input type="text" class="form-control" id="name" name="name" placeholder="Bank Name...." @if(isset($bank)) value="{{$bank->name}}" @endif required autocomplete="off">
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
