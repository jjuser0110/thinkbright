@extends('layouts.app')

@section('title', $class->exists ? __('Edit 1-to-1 class') : __('Add 1-to-1 class'))

@section('body')
<x-page-header :title="$class->exists ? __('Edit 1-to-1 class') : __('Add 1-to-1 class')" :subtitle="__('Student, teacher, weekly slot, fee and teacher commission.')" />
<form method="POST" action="{{ $class->exists ? route('one_to_one.update', $class) : route('one_to_one.store') }}">
  @csrf
  @if (request('back'))<input type="hidden" name="back" value="{{ request('back') }}">@endif
  @if ($class->exists) @method('PUT') @endif
  <div class="row g-4 tb-form-layout">
    <div class="col-lg-8">
      <div class="card mb-4">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-chalkboard-user"></i>{{ __('Class') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label tb-required" for="student_id">{{ __('Student') }}</label>
              <select class="form-select tb-select2" id="student_id" name="student_id" required>
                <option value="">{{ __('-- Select Student --') }}</option>
                @foreach ($students as $s)
                  <option value="{{ $s->id }}" @selected(old('student_id', $class->student_id) == $s->id)>{{ $s->displayName() }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label tb-required" for="teacher_id">{{ __('Teacher') }}</label>
              <select class="form-select tb-select2" id="teacher_id" name="teacher_id" required>
                <option value="">{{ __('-- Select Teacher --') }}</option>
                @foreach ($teachers as $t)
                  <option value="{{ $t->id }}" @selected(old('teacher_id', $class->teacher_id) == $t->id)>{{ $t->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-12">
              <label class="form-label tb-required" for="subject">{{ __('Subject') }}</label>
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
              <label class="form-label tb-required" for="day">{{ __('Day') }}</label>
              <select class="form-select" id="day" name="day" required>
                @foreach (\App\Models\OneToOneClass::DAYS as $num => $name)
                  <option value="{{ $num }}" @selected(old('day', $class->day) == $num)>{{ __($name) }}</option>
                @endforeach
              </select>
            </div>
            @else
            {{-- New class: tick every day it runs (2 ticks = 2 times a week, same time). --}}
            <div class="col-md-12">
              <label class="form-label tb-required mb-1">{{ __('Days (tick every day of the week)') }}</label>
              @php $oldDays = array_map('intval', (array) old('days', [now()->dayOfWeekIso <= 5 ? now()->dayOfWeekIso : 1])); @endphp
              <div class="d-flex flex-wrap gap-3">
                @foreach (\App\Models\OneToOneClass::DAYS as $num => $name)
                  <label class="d-flex align-items-center gap-1 text-sm mb-0"><input type="checkbox" class="tb-tick" name="days[]" value="{{ $num }}" data-day @checked(in_array($num, $oldDays, true))> {{ __(substr($name, 0, 3)) }}</label>
                @endforeach
              </div>
            </div>
            @endif
            <div class="col-12" data-pick-wrap>
              <button type="button" class="btn btn-sm btn-outline-primary mb-0" data-pick-calendar><i class="fa-regular fa-calendar me-1"></i>{{ __('Pick on calendar') }}</button>
              <span class="text-xs text-secondary ms-2">{{ __('See when the teacher and the student are free, then click a time.') }}</span>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="start_time">{{ __('Start') }}</label>
              <input type="time" class="form-control" id="start_time" name="start_time" value="{{ old('start_time', substr((string) $class->start_time, 0, 5)) }}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="end_time">{{ __('End') }}</label>
              <input type="time" class="form-control" id="end_time" name="end_time" value="{{ old('end_time', substr((string) $class->end_time, 0, 5)) }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label tb-required" for="start_date">{{ __('Start date') }}</label>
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

      <div class="card">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-money-bill"></i>{{ __('Fee & commission') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="per_lesson">{{ __('Fee per lesson (RM)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="per_lesson" placeholder="{{ __('Optional: fills the monthly fee') }}">
            <div class="form-text">{{ __('Monthly fee = per lesson × :n lessons (Fee Setting).', ['n' => $lessons]) }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label tb-required" for="monthly_fee">{{ __('Fee (RM / month)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="monthly_fee" name="monthly_fee" value="{{ old('monthly_fee', $class->monthly_fee) }}" required>
            <div class="form-text">{{ __("Added to the student's monthly bill (1-to-1 column).") }}</div>
            @php $defaultFee = \App\Models\Setting::oneToOneFee(); @endphp
            @if ($defaultFee > 0)
              {{-- Fee Setting default, one click away; the class still keeps its own fee. --}}
              <div class="form-text d-flex flex-wrap align-items-center gap-2">
                <span>{{ __('Default (Fee Setting)') }}: RM {{ number_format($defaultFee, 2) }}</span>
                <button type="button" class="btn btn-link btn-sm p-0 m-0" id="use-default-fee" data-fee="{{ number_format($defaultFee, 2, '.', '') }}">{{ __('Use default') }}</button>
              </div>
            @endif
          </div>
          <div class="col-md-6">
            <label class="form-label tb-required" for="commission_percent">{{ __('Teacher commission (%)') }}</label>
            <input type="number" step="0.01" min="0" max="100" class="form-control" id="commission_percent" name="commission_percent" value="{{ old('commission_percent', $class->commission_percent ?? 50) }}" required>
          </div>
          </div>
        </div>
      </div>
    </div>

    {{-- Summary with the Save button: stays in view while scrolling on desktop, at the bottom on phones. --}}
    <div class="col-lg-4">
      <div class="card tb-summary-card">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Class & fee summary') }}</h2></div>
        <div class="card-body">
          <div class="tb-summary text-sm">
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
          <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
            <a href="{{ request('back') && str_starts_with(request('back'), url('/')) ? request('back') : route('one_to_one.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
            <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="mt-4">@include('layouts.partials.class_clash')</div>
</form>

@include('one_to_one._calendar')
@push('scripts')
<script>
  (function () {
    var teacher = document.getElementById('teacher_id'), student = document.getElementById('student_id'), wrap = document.querySelector('[data-pick-wrap]');
    var st = document.getElementById('start_time'), et = document.getElementById('end_time'), daySelect = document.getElementById('day');
    var ticks = function () { return document.querySelectorAll('[data-day]'); };
    document.querySelector('[data-pick-calendar]').addEventListener('click', function () {
      tbCalendar.open({
        teacherId: teacher.value, teacherName: teacher.value ? teacher.options[teacher.selectedIndex].text : '', studentId: student.value,
        teachers: Array.prototype.filter.call(teacher.options, function (o) { return o.value; }).map(function (o) { return { id: +o.value, name: o.text }; }),
        setTeacher: function (id) { teacher.value = id; if (window.jQuery) jQuery(teacher).trigger('change'); },
        from: document.getElementById('start_date').value, except: @json($class->id),
        chosen: function () {
          var days = daySelect ? [+daySelect.value] : Array.prototype.filter.call(ticks(), function (c) { return c.checked; }).map(function (c) { return +c.value; });
          return { time: st.value, days: days };
        },
        pick: function (day, time) {
          if (daySelect) { daySelect.value = day; }
          else {
            if (st.value !== time) ticks().forEach(function (c) { c.checked = false; });
            var box = document.querySelector('[data-day][value="' + day + '"]');
            if (box) { box.checked = st.value !== time ? true : !box.checked; box.dispatchEvent(new Event('change')); }
          }
          st.value = time; et.value = tbCalendar.plus90(time);
        },
      });
    });
  })();
</script>
@endpush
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
    var useDefault = document.getElementById('use-default-fee');
    if (useDefault) useDefault.addEventListener('click', function () { fee.value = useDefault.dataset.fee; fee.dispatchEvent(new Event('input')); });
    if (window.jQuery && jQuery.fn.select2) {
      jQuery('.tb-select2').select2({ width: '100%' });
    }
  })();
</script>
@endpush
@endsection
