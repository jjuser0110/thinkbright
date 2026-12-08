@extends('layouts.app')

@section('title', __('Fee Setting'))

@section('body')
<div class="row g-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header pb-0">
        <h6 class="mb-0">{{ __('Default monthly fees') }}</h6>
        <p class="text-sm text-secondary mb-0">{{ __('Used for every enrolled student unless a custom amount is set on the student.') }}</p>
      </div>
      <div class="card-body">
        <form method="POST" action="{{ route('fee_setting.update') }}">
          @csrf
          <div class="mb-3">
            <label class="form-label" for="daycare_fee">{{ __('Daycare fee (RM / month)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="daycare_fee" name="daycare_fee" value="{{ old('daycare_fee', $daycareFee) }}" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="bath_lunch_fee">{{ __('Bath & lunch fee (RM / month)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="bath_lunch_fee" name="bath_lunch_fee" value="{{ old('bath_lunch_fee', $bathLunchFee) }}" required>
          </div>
          <hr class="horizontal dark my-3">
          <h6 class="text-sm mb-2">{{ __('How the monthly bill is worked out') }}</h6>
          <div class="form-check form-switch mb-1">
            <input class="form-check-input" type="checkbox" id="bill_by_attendance" name="bill_by_attendance" value="1" @checked(old('bill_by_attendance', $billByAttendance))>
            <label class="form-check-label" for="bill_by_attendance">{{ __('Charge by days present and lessons taken') }}</label>
          </div>
          <div class="form-text mb-3">{{ __('Off: the full monthly fee. On: daycare and bath & lunch by the days the student came, 1-to-1 by lessons (cancelled lessons not charged), using the numbers below.') }}</div>
          <div class="mb-3">
            <label class="form-label" for="days_per_month">{{ __('Days in a month (for the daily price)') }}</label>
            <input type="number" step="1" min="1" max="31" class="form-control" id="days_per_month" name="days_per_month" value="{{ old('days_per_month', $daysPerMonth) }}" required>
            <div class="form-text" id="daily-hint"></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="one_to_one_lessons">{{ __('1-to-1 lessons in a month') }}</label>
            <input type="number" step="1" min="1" max="10" class="form-control" id="one_to_one_lessons" name="one_to_one_lessons" value="{{ old('one_to_one_lessons', $oneToOneLessons) }}" required>
            <div class="form-text">{{ __('One lesson = the class monthly fee ÷ this. At most this many lessons are charged in a month; cancelled lessons are not charged.') }}</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="handling_commission_percent">{{ __('Handling teacher commission (%)') }}</label>
            <input type="number" step="0.01" min="0" max="100" class="form-control" id="handling_commission_percent" name="handling_commission_percent" value="{{ old('handling_commission_percent', $handlingPercent) }}">
            <div class="form-text">{{ __('% of the teaching teacher\'s commission for each completed lesson (10%: RM27.50 → RM2.75).') }}</div>
          </div>
          <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-start">
        <div>
          <h6 class="mb-0">{{ __('Transport fee by school') }}</h6>
          <p class="text-sm text-secondary mb-0">{{ __('Set on each school in School Setting.') }}</p>
        </div>
        <a href="{{ route('school.index') }}" class="btn btn-sm btn-outline-secondary mb-0">{{ __('School Setting') }}</a>
      </div>
      <div class="card-body pt-2" style="max-height:420px;overflow-y:auto">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>{{ __('School') }}</th><th class="text-end">{{ __('Transport (RM)') }}</th></tr></thead>
          <tbody>
            @foreach ($schools as $s)
              <tr>
                <td class="text-sm">{{ $s->name }}</td>
                <td class="text-sm text-end">
                  @if (! is_null($s->transport_fee))
                    {{ number_format($s->transport_fee, 2) }}
                  @else
                    <a href="{{ route('school.edit', $s) }}" class="text-warning">{{ __('Not set') }}</a>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@push('scripts')
<script>
  (function () {
    var d = document.getElementById('days_per_month'), f = document.getElementById('daycare_fee'), b = document.getElementById('bath_lunch_fee'), out = document.getElementById('daily-hint');
    var tpl = @json(__('Daycare and bath & lunch are charged per day the student came: daycare RM :daycare a day, bath & lunch RM :lunch a day.'));
    function upd() {
      var n = parseInt(d.value, 10) || 1;
      out.textContent = tpl.replace(':daycare', ((parseFloat(f.value) || 0) / n).toFixed(2)).replace(':lunch', ((parseFloat(b.value) || 0) / n).toFixed(2));
    }
    [d, f, b].forEach(function (el) { el.addEventListener('input', upd); });
    upd();
  })();
</script>
@endpush
@endsection
