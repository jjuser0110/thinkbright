@extends('layouts.app')

@section('title', __('Arrange make-up'))

@section('body')
@php
  $class = $lesson->oneToOneClass;
  $plan = old('plan', $lesson->plan ?? ($lesson->reason === 'teacher_leave' ? 'cover' : 'makeup'));
@endphp
<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header pb-0"><h6 class="mb-0">{{ __('Arrange make-up') }}</h6></div>
      <div class="card-body">
        <div class="p-3 mb-3 rounded bg-gray-100 text-sm">
          <strong>{{ $lesson->student?->name }}</strong> · {{ $class->subject }}<br>
          {{ __('Missed lesson') }}: {{ $lesson->missed_date->format('l, d M Y') }} · {{ $class->timeRange() }} · {{ $class->teacher?->name }}<br>
          {{ __('Reason') }}: {{ $lesson->reasonLabel() }}
        </div>

        <form method="POST" action="{{ route('makeup.update', $lesson) }}">
          @csrf
          @method('PUT')
          <div class="mb-3">
            @foreach (\App\Models\MakeupLesson::PLANS as $key => $label)
              <div class="form-check">
                <input class="form-check-input" type="radio" name="plan" id="plan_{{ $key }}" value="{{ $key }}" @checked($plan === $key)>
                <label class="form-check-label" for="plan_{{ $key }}">{{ __($label) }}</label>
              </div>
            @endforeach
          </div>

          <div class="row g-3" id="when" @if ($plan !== 'makeup') style="display:none" @endif>
            <div class="col-md-4">
              <label class="form-label" for="makeup_date">{{ __('Date') }}</label>
              <input type="date" class="form-control" id="makeup_date" name="makeup_date" value="{{ old('makeup_date', $lesson->plan === 'makeup' ? $lesson->makeup_date?->toDateString() : '') }}">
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
            <select class="form-select" id="teacher_id" name="teacher_id">
              <option value="">{{ __('-- Select Teacher --') }}</option>
              @php $teacherId = old('teacher_id', $lesson->teacher_id ?? ($lesson->reason === 'teacher_leave' ? null : $class->teacher_id)); @endphp
              @foreach ($teachers as $t)
                <option value="{{ $t->id }}" @selected($teacherId == $t->id)>{{ $t->name }}@if ($t->id === $class->teacher_id) ({{ __('class teacher') }})@endif</option>
              @endforeach
            </select>
          </div>

          <div class="mt-3">
            <label class="form-label" for="apply_month">{{ __('Deduct the fee from the bill of (if cancelled)') }}</label>
            <input type="month" class="form-control" id="apply_month" name="apply_month" value="{{ old('apply_month', $lesson->plan === 'none' ? ($lesson->apply_month ?? $lesson->nextMonth()) : $lesson->nextMonth()) }}">
            <div class="form-text">{{ __('Absent in :month. Cancelled: one lesson (RM:price) comes off the bill of this month. Make-up: counted in the month of the make-up date.', ['month' => $lesson->missed_date->format('M Y'), 'price' => number_format(\App\Support\Commission::lessonPrice($class), 2)]) }}</div>
          </div>

          <div class="mt-3">
            <label class="form-label" for="note">{{ __('Note') }}</label>
            <input type="text" class="form-control" id="note" name="note" maxlength="255" value="{{ old('note', $lesson->note) }}">
          </div>

          <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
            <a href="{{ route('makeup.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  document.querySelectorAll('input[name=plan]').forEach(function (r) {
    r.addEventListener('change', function () {
      document.getElementById('when').style.display = this.value === 'makeup' ? '' : 'none';
      document.getElementById('who').style.display = this.value === 'none' ? 'none' : '';
    });
  });
</script>
@endpush
