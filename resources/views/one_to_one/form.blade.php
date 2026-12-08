@extends('layouts.app')

@section('title', $class->exists ? __('Edit 1-to-1 class') : __('Add 1-to-1 class'))

@section('body')
<form method="POST" action="{{ $class->exists ? route('one_to_one.update', $class) : route('one_to_one.store') }}">
  @csrf
  @if ($class->exists) @method('PUT') @endif
  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card h-100">
        <div class="card-header pb-0"><h6 class="mb-0">{{ __('Class') }}</h6></div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="student_id">{{ __('Student') }} *</label>
              <select class="form-select tb-select2" id="student_id" name="student_id" required>
                <option value="">{{ __('-- Select Student --') }}</option>
                @foreach ($students as $s)
                  <option value="{{ $s->id }}" @selected(old('student_id', $class->student_id) == $s->id)>{{ $s->displayName() }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="teacher_id">{{ __('Teacher') }} *</label>
              <select class="form-select tb-select2" id="teacher_id" name="teacher_id" required>
                <option value="">{{ __('-- Select Teacher --') }}</option>
                @foreach ($teachers as $t)
                  <option value="{{ $t->id }}" @selected(old('teacher_id', $class->teacher_id) == $t->id)>{{ $t->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-12">
              <label class="form-label" for="subject">{{ __('Subject') }} *</label>
              @php $subject = old('subject', $class->subject); @endphp
              <select class="form-select" id="subject" name="subject" required>
                <option value="">{{ __('-- Select Subject --') }}</option>
                @foreach (\App\Models\OneToOneClass::SUBJECTS as $short => $full)
                  <option value="{{ $short }}" @selected($subject === $short)>{{ $short === $full ? $full : $short.' – '.$full }}</option>
                @endforeach
                @if ($subject && ! array_key_exists($subject, \App\Models\OneToOneClass::SUBJECTS))
                  <option value="{{ $subject }}" selected>{{ $subject }}</option>
                @endif
              </select>
            </div>
            @if ($class->exists)
            <div class="col-md-4">
              <label class="form-label" for="day">{{ __('Day') }} *</label>
              <select class="form-select" id="day" name="day" required>
                @foreach (\App\Models\OneToOneClass::DAYS as $num => $name)
                  <option value="{{ $num }}" @selected(old('day', $class->day) == $num)>{{ __($name) }}</option>
                @endforeach
              </select>
            </div>
            @else
            {{-- New class: tick every day it runs (2 ticks = 2 times a week, same time). --}}
            <div class="col-md-12">
              <label class="form-label mb-1">{{ __('Days (tick every day of the week)') }} *</label>
              @php $oldDays = array_map('intval', (array) old('days', [now()->dayOfWeekIso <= 5 ? now()->dayOfWeekIso : 1])); @endphp
              <div class="d-flex flex-wrap gap-3">
                @foreach (\App\Models\OneToOneClass::DAYS as $num => $name)
                  <label class="d-flex align-items-center gap-1 text-sm mb-0"><input type="checkbox" class="tb-tick" name="days[]" value="{{ $num }}" data-day @checked(in_array($num, $oldDays, true))> {{ __(substr($name, 0, 3)) }}</label>
                @endforeach
              </div>
            </div>
            @endif
            <div class="col-md-4">
              <label class="form-label" for="start_time">{{ __('Start') }} *</label>
              <input type="time" class="form-control" id="start_time" name="start_time" value="{{ old('start_time', substr((string) $class->start_time, 0, 5)) }}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="end_time">{{ __('End') }} *</label>
              <input type="time" class="form-control" id="end_time" name="end_time" value="{{ old('end_time', substr((string) $class->end_time, 0, 5)) }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="start_date">{{ __('Start date') }} *</label>
              <input type="date" class="form-control" id="start_date" name="start_date" value="{{ old('start_date', $class->start_date?->format('Y-m-d')) }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="end_date">{{ __('End date') }}</label>
              <input type="date" class="form-control" id="end_date" name="end_date" value="{{ old('end_date', $class->end_date?->format('Y-m-d')) }}">
              <div class="form-text">{{ __('Leave empty if ongoing.') }}</div>
            </div>
            <div class="col-md-12">
              <label class="form-label" for="remarks">{{ __('Remarks') }}</label>
              <input type="text" class="form-control" id="remarks" name="remarks" value="{{ old('remarks', $class->remarks) }}">
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card h-100">
        <div class="card-header pb-0"><h6 class="mb-0">{{ __('Fee & commission') }}</h6></div>
        <div class="card-body">
          <div class="mb-3">
            <label class="form-label" for="per_lesson">{{ __('Fee per lesson (RM)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="per_lesson" placeholder="{{ __('Optional: fills the monthly fee') }}">
            <div class="form-text">{{ __('Monthly fee = per lesson × :n lessons (Fee Setting).', ['n' => $lessons]) }}</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="monthly_fee">{{ __('Fee (RM / month)') }} *</label>
            <input type="number" step="0.01" min="0" class="form-control" id="monthly_fee" name="monthly_fee" value="{{ old('monthly_fee', $class->monthly_fee) }}" required>
            <div class="form-text">{{ __("Added to the student's monthly bill (1-to-1 column).") }}</div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="commission_percent">{{ __('Teacher commission (%)') }} *</label>
            <input type="number" step="0.01" min="0" max="100" class="form-control" id="commission_percent" name="commission_percent" value="{{ old('commission_percent', $class->commission_percent ?? 50) }}" required>
          </div>
          <div class="border-top pt-3 text-sm">
            <div class="d-flex justify-content-between"><span>{{ __('1 week') }}</span><strong><span id="per-week">1</span> {{ __('time(s)') }}</strong></div>
            <div class="d-flex justify-content-between"><span>{{ __('1 month') }}</span><strong><span id="per-month">{{ $lessons }}</span> {{ __('time(s)') }}</strong></div>
            <div class="d-flex justify-content-between"><span>{{ __('Total fee per month') }}</span><strong>RM <span id="fee-total">0.00</span></strong></div>
            <div class="d-flex justify-content-between"><span>{{ __('Commission per month') }}</span><strong>RM <span id="commission-preview">0.00</span></strong></div>
            <div class="form-text" id="each-day-note" style="display:none">{{ __('The fee above is for each day; the bill shows the total.') }}</div>
          </div>
          <div class="form-check form-switch ps-0 d-flex align-items-center mt-4">
            <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $class->is_active ?? true))>
            <label class="form-check-label mb-0" for="is_active">{{ __('Active') }}</label>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="mt-4">@include('layouts.partials.class_clash')</div>
  <div class="d-flex gap-2 mt-2">
    <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
    <a href="{{ route('one_to_one.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
  </div>
</form>

@push('scripts')
<script>
  (function () {
    // A lesson is 1 hour 30 minutes: fill the end time from the start time when it is empty.
    var st = document.getElementById('start_time'), et = document.getElementById('end_time');
    if (st && et) st.addEventListener('change', function () {
      if (et.value || !st.value) return;
      var p = st.value.split(':'), m = (+p[0]) * 60 + (+p[1]) + 90;
      if (m < 24 * 60) et.value = String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
    });
    var fee = document.getElementById('monthly_fee'), pct = document.getElementById('commission_percent'), out = document.getElementById('commission-preview');
    var per = document.getElementById('per_lesson'), lessons = {{ $lessons }};
    function times() { var d = document.querySelectorAll('[data-day]'); if (!d.length) return 1; var n = 0; d.forEach(function (c) { if (c.checked) n++; }); return n; }
    function update() {
      var n = times(), total = (parseFloat(fee.value) || 0) * n;
      document.getElementById('per-week').textContent = n;
      document.getElementById('per-month').textContent = n * lessons;
      document.getElementById('fee-total').textContent = total.toFixed(2);
      document.getElementById('each-day-note').style.display = n > 1 ? '' : 'none';
      out.textContent = (total * (parseFloat(pct.value) || 0) / 100).toFixed(2);
    }
    per.addEventListener('input', function () { if (per.value !== '') fee.value = ((parseFloat(per.value) || 0) * lessons).toFixed(2); update(); });
    fee.addEventListener('input', function () { per.value = fee.value ? ((parseFloat(fee.value) || 0) / lessons).toFixed(2) : ''; update(); });
    if (fee.value) per.value = ((parseFloat(fee.value) || 0) / lessons).toFixed(2);
    document.querySelectorAll('[data-day]').forEach(function (c) { c.addEventListener('change', update); });
    pct.addEventListener('input', update); update();
    if (window.jQuery && jQuery.fn.select2) {
      jQuery('.tb-select2').select2({ width: '100%' });
    }
  })();
</script>
@endpush
@endsection
