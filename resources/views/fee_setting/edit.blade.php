@extends('layouts.app')

@section('title', __('Fee Setting'))

@section('body')
<x-page-header :title="__('Fee Setting')" :subtitle="__('Default prices for everyone. A student can have their own amount on the student form. Unpaid bills of this month update after saving.')" />
<form method="POST" action="{{ route('fee_setting.update') }}">
  @csrf
  <div class="row g-4">
    <div class="col-xl-8 d-flex flex-column gap-4">
      <div class="card">
        <div class="card-header pb-0"><h6 class="tb-card-title"><i class="fa-solid fa-child-reaching me-1"></i>{{ __('Daycare') }}</h6></div>
        <div class="card-body row g-3">
          <div class="col-sm-6">
            <label class="form-label" for="daycare_fee">{{ __('Daycare (RM / month)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="daycare_fee" name="daycare_fee" value="{{ old('daycare_fee', $daycareFee) }}" required>
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="bath_lunch_fee">{{ __('Bath & lunch (RM / month)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="bath_lunch_fee" name="bath_lunch_fee" value="{{ old('bath_lunch_fee', $bathLunchFee) }}" required>
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="lunch_meal_price">{{ __('Lunch per meal, no Bath & Lunch (RM)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="lunch_meal_price" name="lunch_meal_price" value="{{ old('lunch_meal_price', $lunchMealPrice) }}">
            <div class="form-text">{{ __("A student without Bath & Lunch who eats on the Lunch list pays this per meal on that month's bill.") }}</div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-header pb-0"><h6 class="tb-card-title"><i class="fa-solid fa-chalkboard-user me-1"></i>{{ __('1-to-1 classes') }}</h6></div>
        <div class="card-body row g-3">
          <div class="col-sm-6">
            <label class="form-label" for="one_to_one_fee">{{ __('Fee for a new class (RM / month)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="one_to_one_fee" name="one_to_one_fee" value="{{ old('one_to_one_fee', $oneToOneFee) }}">
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="one_to_one_lessons">{{ __('Lessons in a month') }}</label>
            <input type="number" step="1" min="1" max="10" class="form-control" id="one_to_one_lessons" name="one_to_one_lessons" value="{{ old('one_to_one_lessons', $oneToOneLessons) }}" required>
          </div>
          <div class="col-12 form-text mt-1" id="lesson-hint"></div>
          <div class="col-sm-6">
            <label class="form-label" for="handling_commission_percent">{{ __('Handling teacher commission (%)') }}</label>
            <input type="number" step="0.01" min="0" max="100" class="form-control" id="handling_commission_percent" name="handling_commission_percent" value="{{ old('handling_commission_percent', \App\Support\Commission::handlingPercent()) }}">
            <div class="form-text">{{ __('% of the teaching teacher\'s commission for each completed lesson (10%: RM27.50 → RM2.75).') }}</div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-header pb-0"><h6 class="tb-card-title"><i class="fa-solid fa-calculator me-1"></i>{{ __('How the monthly bill is worked out') }}</h6></div>
        <div class="card-body">
          <div class="form-check form-switch mb-1">
            <input class="form-check-input" type="checkbox" id="bill_by_attendance" name="bill_by_attendance" value="1" @checked(old('bill_by_attendance', $billByAttendance))>
            <label class="form-check-label" for="bill_by_attendance">{{ __('Charge by days attended and lessons taken') }}</label>
          </div>
          <div class="form-text mb-3">{{ __('Off: the full monthly fee. On: daycare and bath & lunch by the days the student came, 1-to-1 by lessons (cancelled lessons not charged).') }}</div>
          <div id="by-days">
            <label class="form-label" for="days_per_month">{{ __('Days in a month (for the daily price)') }}</label>
            <input type="number" step="1" min="1" max="31" class="form-control" id="days_per_month" name="days_per_month" value="{{ old('days_per_month', $daysPerMonth) }}" required style="max-width:8rem">
            <div class="form-text" id="daily-hint"></div>
          </div>
        </div>
      </div>
    </div>

  </div>

  <p class="text-xs text-secondary mt-3 mb-0">{{ __('Transport fee is set on each school in') }} <a href="{{ route('school.index') }}">{{ __('School Setting') }}</a>.</p>
  <x-form-actions>
    <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
  </x-form-actions>
</form>
@push('scripts')
<script>
  (function () {
    var d = document.getElementById('days_per_month'), f = document.getElementById('daycare_fee'), b = document.getElementById('bath_lunch_fee'), out = document.getElementById('daily-hint');
    var sw = document.getElementById('bill_by_attendance'), box = document.getElementById('by-days');
    var o = document.getElementById('one_to_one_fee'), n1 = document.getElementById('one_to_one_lessons'), lessonOut = document.getElementById('lesson-hint');
    var tpl = @json(__('Daycare and bath & lunch are charged per day the student came: daycare RM :daycare a day, bath & lunch RM :lunch a day.'));
    var lessonTpl = @json(__('One lesson = RM :price (monthly fee ÷ lessons). At most this many lessons are charged in a month.'));
    function upd() {
      var n = parseInt(d.value, 10) || 1;
      out.textContent = tpl.replace(':daycare', ((parseFloat(f.value) || 0) / n).toFixed(2)).replace(':lunch', ((parseFloat(b.value) || 0) / n).toFixed(2));
      lessonOut.textContent = lessonTpl.replace(':price', ((parseFloat(o.value || o.placeholder) || 0) / (parseInt(n1.value, 10) || 1)).toFixed(2));
      box.style.display = sw.checked ? '' : 'none';
    }
    [d, f, b, o, n1, sw].forEach(function (el) { el.addEventListener('input', upd); el.addEventListener('change', upd); });
    upd();
  })();
</script>
@endpush
@endsection
