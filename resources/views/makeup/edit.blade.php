@extends('layouts.app')

@section('title', __('Arrange make-up'))

@section('body')
@php
  $class = $lesson->oneToOneClass;
  $plan = old('plan', $lesson->plan ?? ($lesson->reason === 'teacher_leave' ? 'cover' : 'makeup'));
  $offBill = $lesson->alreadyOffBill();
@endphp
<x-page-header :title="__('Arrange make-up')" :subtitle="__('Scheduling make-up for :name (:subject)', ['name' => $lesson->student?->name, 'subject' => $class->subject])" />
<form method="POST" action="{{ route('makeup.update', $lesson) }}">
  @csrf
  @method('PUT')
<div class="row g-4 tb-form-layout">
  <div class="col-lg-8">
    <div class="card">
      <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-regular fa-calendar-plus"></i>{{ __('Arrange make-up') }}</h2></div>
      <div class="card-body">
          <div class="mb-3">
            @foreach (\App\Models\MakeupLesson::PLANS as $key => $label)
              <div class="form-check">
                <input class="form-check-input" type="radio" name="plan" id="plan_{{ $key }}" value="{{ $key }}" @checked($plan === $key)>
                <label class="form-check-label" for="plan_{{ $key }}">{{ __($label) }}@if ($key === 'makeup') ({{ __('no deduction') }})@elseif ($key === 'none' && $offBill) ({{ __('already not charged') }})@elseif ($key === 'none') ({{ __('deduct RM:amount', ['amount' => number_format(\App\Support\Commission::lessonPrice($class, $lesson->missed_date->toDateString()), 2)]) }})@endif</label>
              </div>
            @endforeach
          </div>

          <div class="row g-3" id="when" @if ($plan !== 'makeup') style="display:none" @endif>
            <div class="col-12">
              <button type="button" class="btn btn-sm btn-outline-primary mb-0" data-pick-calendar><i class="fa-regular fa-calendar me-1"></i>{{ __('Pick on calendar') }}</button>
              <span class="text-xs text-secondary ms-2">{{ __('See one week: who is free, and when the student is busy. Click a time to fill the date and time.') }}</span>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="makeup_date">{{ __('Date') }}</label>
              <input type="date" class="form-control @error('makeup_date') is-invalid @enderror" id="makeup_date" name="makeup_date" min="{{ $lesson->missed_date->copy()->min(today())->toDateString() }}" value="{{ old('makeup_date', $lesson->plan === 'makeup' ? $lesson->makeup_date?->toDateString() : '') }}">
              @error('makeup_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
              <label class="form-label" for="start_time">{{ __('Start') }}</label>
              <input type="time" class="form-control" id="start_time" name="start_time" value="{{ old('start_time', substr($lesson->start_time ?? $class->start_time, 0, 5)) }}">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="end_time">{{ __('End') }}</label>
              <input type="time" class="form-control" id="end_time" name="end_time" value="{{ old('end_time', substr($lesson->end_time ?? $class->end_time, 0, 5)) }}">
            </div>
          </div>

          <div class="mt-3" id="who" @if ($plan === 'none') style="display:none" @endif>
            <label class="form-label" for="teacher_id">{{ __('Teacher') }}</label>
            <select class="form-select @error('teacher_id') is-invalid @enderror" id="teacher_id" name="teacher_id">
              <option value="">{{ __('-- Select Teacher --') }}</option>
              @php $teacherId = old('teacher_id', $lesson->teacher_id ?? ($lesson->reason === 'teacher_leave' ? null : $class->teacher_id)); @endphp
              @foreach ($teachers as $t)
                <option value="{{ $t->id }}" @selected($teacherId == $t->id) data-name="{{ $t->name }}@if ($t->id === $class->teacher_id) ({{ __('class teacher') }})@endif" @isset($coverBusy[$t->id]) data-busy="{{ $coverBusy[$t->id] }}" @endisset>{{ $t->name }}@if ($t->id === $class->teacher_id) ({{ __('class teacher') }})@endif</option>
              @endforeach
            </select>
            @error('teacher_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text" id="cover-hint" @if ($plan !== 'cover') style="display:none" @endif>{{ __(':free teachers free at :time on :date. Busy ones are greyed out.', ['free' => $teachers->count() - count(array_intersect_key($coverBusy, $teachers->keyBy('id')->all())), 'time' => $class->timeRange(), 'date' => $lesson->missed_date->format('d M')]) }}</div>
          </div>

          <div class="mt-3" id="deduct" @if ($plan !== 'none') style="display:none" @endif>
            @if ($offBill)
            <div class="form-text">{{ __('This lesson was marked Cancelled, so its month already does not charge it. Nothing more is deducted.') }}</div>
            @else
            <label class="form-label" for="apply_month">{{ __('Deduct RM:amount from the bill of', ['amount' => number_format(\App\Support\Commission::lessonPrice($class, $lesson->missed_date->toDateString()), 2)]) }}</label>
            <input type="month" class="form-control" id="apply_month" name="apply_month" value="{{ old('apply_month', $lesson->plan === 'none' ? ($lesson->apply_month ?? $lesson->nextMonth()) : $lesson->nextMonth()) }}">
            @endif
          </div>

          <div class="mt-3">
            <label class="form-label" for="note">{{ __('Note') }}</label>
            <input type="text" class="form-control" id="note" name="note" maxlength="255" value="{{ old('note', $lesson->note) }}">
          </div>

          <div class="mt-4">@include('layouts.partials.class_clash')</div>
      </div>
    </div>
  </div>

  {{-- The missed lesson, with Back / Save: stays in view on desktop, at the bottom on phones. --}}
  <div class="col-lg-4">
    <div class="card tb-summary-card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Missed lesson') }}</h2></div>
      <div class="card-body">
        <div class="tb-summary text-sm">
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Student') }}</span><strong class="text-end">{{ $lesson->student?->name }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Subject') }}</span><strong class="text-end">{{ $class->subject }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Date') }}</span><strong class="text-end">{{ $lesson->missed_date->format('l, d M Y') }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Time') }}</span><strong class="text-end">{{ $class->timeRange() }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Teacher') }}</span><strong class="text-end">{{ $class->teacher?->name }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Reason') }}</span><span>{{ $lesson->reasonLabel() }}</span></div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
          <a href="{{ route('makeup.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
          <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
        </div>
      </div>
    </div>
  </div>
</div>
</form>
@php($calFrom = today()->max($lesson->missed_date)->toDateString())
@include('one_to_one._calendar')
@push('scripts')
<script>
  (function () {
    var teacher = document.getElementById('teacher_id'), date = document.getElementById('makeup_date');
    var st = document.getElementById('start_time'), et = document.getElementById('end_time');
    document.querySelector('[data-pick-calendar]').addEventListener('click', function () {
      tbCalendar.open({
        week: true, teacherId: teacher.value, teacherName: teacher.value ? teacher.options[teacher.selectedIndex].dataset.name : '',
        teachers: Array.prototype.filter.call(teacher.options, function (o) { return o.value; }).map(function (o) { return { id: +o.value, name: o.dataset.name }; }),
        setTeacher: function (id) { teacher.value = id; },
        studentId: @json($lesson->student_id), exceptMakeup: @json($lesson->id),
        from: date.value || '{{ $calFrom }}',
        chosen: function () { return { time: st.value, date: date.value }; },
        pick: function (day, time, d) { date.value = d; st.value = time; et.value = tbCalendar.plus90(time); date.dispatchEvent(new Event('change')); },
      });
    });
  })();
</script>
@endpush
@endsection

@include('makeup._teacher_leave')
@push('scripts')
<script>
  document.querySelectorAll('input[name=plan]').forEach(function (r) {
    r.addEventListener('change', function () {
      document.getElementById('when').style.display = this.value === 'makeup' ? '' : 'none';
      document.getElementById('who').style.display = this.value === 'none' ? 'none' : '';
      document.getElementById('deduct').style.display = this.value === 'none' ? '' : 'none';
      coverMode(this.value === 'cover');
    });
  });
  // Cover teacher: same time as the missed lesson, so busy teachers are greyed out with the reason.
  // Another day: only those on leave at the chosen date and time.
  function coverMode(on) {
    document.getElementById('cover-hint').style.display = on ? '' : 'none';
    document.querySelectorAll('#teacher_id option[data-name]').forEach(function (o) {
      var busy = on && o.dataset.busy, away = ! on && tbOnLeave(o.value, val('makeup_date'), val('start_time'), val('end_time'));
      o.disabled = !!busy || away;
      o.textContent = o.dataset.name + (away ? ' — ' + @json(__('On leave')) : busy ? ' — ' + @json(__('busy')) + ': ' + o.dataset.busy : (on ? ' ✓ ' + @json(__('free')) : ''));
    });
  }
  function val(id) { return document.getElementById(id).value; }
  ['makeup_date', 'start_time', 'end_time'].forEach(function (id) {
    document.getElementById(id).addEventListener('change', function () { coverMode(document.getElementById('plan_cover').checked); });
  });
  coverMode(@json($plan === 'cover'));
</script>
@endpush
