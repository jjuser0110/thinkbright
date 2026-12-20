@extends('layouts.app')

@section('title', __('Fee Setting'))

@php
  // Number boxes, plain like the other forms (the unit is in the label).
  $rmBox = fn ($name, $value, $attrs = '') => '<input type="number" step="0.01" min="0" class="form-control" id="'.$name.'" name="'.$name.'" value="'.e($value).'" '.$attrs.'>';
  $pctBox = fn ($name, $value) => '<input type="number" step="0.01" min="0" max="100" class="form-control" id="'.$name.'" name="'.$name.'" value="'.e($value).'">';
@endphp

@section('body')
<x-page-header :title="__('Fee Setting')" :subtitle="__('Default prices. A student can have their own price on the student form.')" />

<form method="POST" action="{{ route('fee_setting.update') }}" id="fee-form">
  @csrf
  <div class="row g-4">
    {{-- Daycare --}}
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="tb-card-head">
          <div>
            <h2 class="tb-card-title"><i class="fa-solid fa-house-chimney me-1"></i>{{ __('Daycare (Mon–Fri)') }}</h2>
            <p class="tb-help mb-0">{{ __('Leave per day empty to work it out by itself.') }}</p>
          </div>
        </div>
        <div class="card-body row g-3 align-content-start">
          <div class="col-6">
            <label class="form-label" for="daycare_fee">{{ __('Daycare (RM / month)') }}</label>
            {!! $rmBox('daycare_fee', old('daycare_fee', $daycareFee), 'required') !!}
          </div>
          <div class="col-6">
            <label class="form-label" for="bath_lunch_fee">{{ __('Bath & lunch (RM / month)') }}</label>
            {!! $rmBox('bath_lunch_fee', old('bath_lunch_fee', $bathLunchFee), 'required') !!}
          </div>
          <div class="col-6">
            <label class="form-label" for="daycare_daily_fee">{{ __('Daycare / day') }} <span class="text-primary fw-normal" id="daycare-auto"></span></label>
            <input type="number" step="0.01" min="0" class="form-control" id="daycare_daily_fee" name="daycare_daily_fee" value="{{ old('daycare_daily_fee', $daycareDailyFee) }}" placeholder="{{ __('Auto') }}">
          </div>
          <div class="col-6">
            <label class="form-label" for="bath_lunch_daily_fee">{{ __('Bath & lunch / day') }} <span class="text-primary fw-normal" id="lunch-auto"></span></label>
            <input type="number" step="0.01" min="0" class="form-control" id="bath_lunch_daily_fee" name="bath_lunch_daily_fee" value="{{ old('bath_lunch_daily_fee', $bathLunchDailyFee) }}" placeholder="{{ __('Auto') }}">
          </div>
          <div class="col-12 border-top pt-3">
            <label class="form-label" for="lunch_meal_price">{{ __('Lunch per meal (RM)') }}</label>
            <div style="max-width:12rem">{!! $rmBox('lunch_meal_price', old('lunch_meal_price', $lunchMealPrice)) !!}</div>
            <div class="form-text">{{ __('For students without Bath & Lunch who eat on the Lunch list.') }}</div>
          </div>
        </div>
      </div>
    </div>

    {{-- 1-to-1 --}}
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="tb-card-head">
          <div>
            <h2 class="tb-card-title"><i class="fa-solid fa-chalkboard-user me-1"></i>{{ __('1-to-1 classes') }}</h2>
            <p class="tb-help mb-0">{{ __('Used when a new class is added.') }}</p>
          </div>
          <span class="tb-status tb-status-success" id="lesson-hint"></span>
        </div>
        <div class="card-body row g-3 align-content-start">
          <div class="col-6">
            <label class="form-label" for="one_to_one_fee">{{ __('New class fee (RM / month)') }}</label>
            {!! $rmBox('one_to_one_fee', old('one_to_one_fee', $oneToOneFee)) !!}
          </div>
          <div class="col-6">
            <label class="form-label" for="one_to_one_lessons">{{ __('Lessons / month') }}</label>
            <input type="number" step="1" min="1" max="10" class="form-control" id="one_to_one_lessons" name="one_to_one_lessons" value="{{ old('one_to_one_lessons', $oneToOneLessons) }}" required>
          </div>
          <div class="col-6">
            <label class="form-label" for="one_to_one_commission">{{ __('Teacher commission (%)') }}</label>
            {!! $pctBox('one_to_one_commission', old('one_to_one_commission', $oneToOneCommission)) !!}
          </div>
          <div class="col-6">
            <label class="form-label" for="handling_commission_percent">{{ __('Handling commission (%)') }}</label>
            {!! $pctBox('handling_commission_percent', old('handling_commission_percent', \App\Support\Commission::handlingPercent())) !!}
            <div class="form-text">{{ __('Default. Can change per teacher.') }}</div>
          </div>
        </div>
      </div>
    </div>

    {{-- Add-ons --}}
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="tb-card-head">
          <div>
            <h2 class="tb-card-title"><i class="fa-solid fa-calendar-plus me-1"></i>{{ __('Add-ons') }}</h2>
            <p class="tb-help mb-0">{{ __('Price list only. Type the amount on the monthly bill (TT Add / Trans Add).') }}</p>
          </div>
        </div>
        <div class="card-body d-flex flex-column gap-3">
          @foreach (['tt_add' => __('TT Add'), 'transport_add' => __('Transport Add')] as $key => $label)
            <div>
              <label class="form-label" for="{{ $key }}_fee">{{ $label }} (RM)</label>
              <div class="d-flex gap-2">
                <input type="number" step="0.01" min="0" class="form-control" id="{{ $key }}_fee" name="{{ $key }}_fee" value="{{ old($key.'_fee', $extraFees[$key]) }}">
                <select class="form-select" name="{{ $key }}_mode" aria-label="{{ $label }}" style="max-width:9rem">
                  <option value="day" @selected(old($key.'_mode', $extraModes[$key]) === 'day')>{{ __('Per day') }}</option>
                  <option value="month" @selected(old($key.'_mode', $extraModes[$key]) === 'month')>{{ __('Per month') }}</option>
                </select>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </div>

    {{-- Billing --}}
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="tb-card-head"><h2 class="tb-card-title"><i class="fa-solid fa-calculator me-1"></i>{{ __('Billing') }}</h2></div>
        <div class="card-body d-flex flex-column justify-content-between">
          <div class="border rounded-3 p-3">
            <div class="form-check form-switch ps-0 d-flex align-items-center mb-1">
              <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="bill_by_attendance" name="bill_by_attendance" value="1" @checked(old('bill_by_attendance', $billByAttendance))>
              <label class="form-check-label mb-0 font-weight-bold d-flex align-items-center" for="bill_by_attendance">{{ __('Deduct absent & leave days') }}</label>
            </div>
            <div class="form-text">{{ __('Off: full monthly fee. On: absent / leave days are taken off, and 1-to-1 cancelled lessons are not charged.') }}</div>
          </div>
          <p class="text-xs text-secondary mt-4 pt-3 border-top mb-0">{{ __('Transport is priced on each student.') }}</p>
        </div>
      </div>
    </div>
  </div>

  <x-form-actions class="align-items-center">
    <span class="text-xs text-secondary me-auto d-none" id="unsaved"><i class="fa-solid fa-circle text-warning me-1" style="font-size:.5rem"></i>{{ __('You have unsaved changes') }}</span>
    <button type="reset" class="btn btn-outline-secondary mb-0">{{ __('Discard') }}</button>
    <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
  </x-form-actions>
</form>
@push('scripts')
<script>
  (function () {
    var form = document.getElementById('fee-form');
    var days = {{ $weekdays }}, f = document.getElementById('daycare_fee'), b = document.getElementById('bath_lunch_fee');
    var o = document.getElementById('one_to_one_fee'), n1 = document.getElementById('one_to_one_lessons');
    var lessonTpl = @json(__('RM :price / lesson'));
    function rm(v) { return '≈ RM ' + v.toFixed(2); }
    // Auto per-day price: monthly fee ÷ Mon–Fri days of this month.
    function upd() {
      document.getElementById('daycare-auto').textContent = rm((parseFloat(f.value) || 0) / days);
      document.getElementById('lunch-auto').textContent = rm((parseFloat(b.value) || 0) / days);
      document.getElementById('lesson-hint').textContent = lessonTpl.replace(':price', ((parseFloat(o.value) || 0) / (parseInt(n1.value, 10) || 1)).toFixed(2));
    }
    form.addEventListener('input', function () { upd(); document.getElementById('unsaved').classList.remove('d-none'); });
    form.addEventListener('change', function () { document.getElementById('unsaved').classList.remove('d-none'); });
    form.addEventListener('reset', function () { setTimeout(function () { upd(); document.getElementById('unsaved').classList.add('d-none'); }); });
    upd();
  })();
</script>
@endpush
@endsection
