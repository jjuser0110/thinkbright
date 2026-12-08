@extends('layouts.app')

@section('body')
<!-- <style>
  .dateformat {
    position: relative;
}

.dateformat:before {
    content: attr(data-date);
}

.dateformat::-webkit-datetime-edit, .dateformat::-webkit-inner-spin-button, .dateformat::-webkit-clear-button {
    display: none;
}

.dateformat::-webkit-calendar-picker-indicator {
    position: absolute;
    top: 10px;
    right: 10px;
    opacity: 1;
}
  </style> -->
<script src="{{ asset('js/jquery-3.4.1.min.js')}}"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.10.3/moment.min.js"></script>
<div>
  <div class="card">
    <div class="card-header pb-0"><h6 class="mb-0">{{ __('Add/Edit Food') }}</h6></div>
      <div class="card-body p-3">
        <div class="row">
              
            <form enctype="multipart/form-data" @if (isset($food)) method="post" action="{{ route('food.update',$food) }}" @else method="post" action="{{ route('food.store') }}" @endif>
              @csrf
              <div class="form-group row">
                @include('branch._field', ['record' => $food ?? null, 'class' => 'col-sm-6 margin_top'])
                <div class="col-sm-6 margin_top">
                <label for="name">Date</label>
                <input type="date" class="form-control dateformat" id="date_of_food" name="date_of_food" data-date="" data-date-format="DD MMMM YYYY" @if(isset($food)) value="{{$food->date_of_food}}" @else value="<?php echo date('Y-m-d'); ?>" @endif required autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                <label for="item">{{ __('What was bought') }}</label>
                <input type="text" class="form-control" id="item" name="item" maxlength="255" value="{{ old('item', isset($food) ? $food->itemName() : '') }}" placeholder="{{ __('e.g. Rice 10kg, chicken 3kg') }}" required autocomplete="off">
                </div>
                <div class="col-sm-6 margin_top">
                <label for="total">{{ __('Total (RM)') }}</label>
                <input type="number" step="0.01" min="0" class="form-control" id="total" name="total" value="{{ old('total', isset($food) ? $food->total : '') }}" required autocomplete="off">
                </div>
              </div>
              <div class="form-group row">
                <div class="col-sm-12 margin_top">
                  <button type="submit" class="btn bg-gradient-primary mb-0 float-right ms-2">{{ __('Save') }}</button>
                  <a class="btn btn-outline-secondary mb-0 float-right" href="{{ route('food.index') }}">{{ __('Back') }}</a>
                </div>
              </div>
            </form>
        </div>
      </div>
    </div>
</div>

<!-- <script>
  $("input").on("change", function() {
    this.setAttribute(
        "data-date",
        moment(this.value, "YYYY-MM-DD")
        .format( this.getAttribute("data-date-format") )
    )
}).trigger("change")
</script> -->
@endsection