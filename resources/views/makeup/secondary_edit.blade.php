@extends('layouts.app')

@section('title', __('Arrange make-up'))

@section('body')
@php
  $whole = $m->isWholeClass();
  $plan = old('plan', $m->plan ?? ($whole ? ($m->reason === 'teacher_leave' ? 'cover' : 'makeup') : 'join'));
  $teacherId = old('teacher_id', $m->teacher_id ?? ($whole && $m->reason !== 'teacher_leave' ? $class->teacher_id : null));
  $chosenJoin = old('join', $m->plan === 'join' && $m->join_class_id ? $m->join_class_id.'|'.$m->makeup_date->toDateString() : null);
@endphp
<x-page-header :title="__('Arrange make-up')" :subtitle="$whole ? __('Secondary :class: the whole class missed this lesson.', ['class' => $class->subject.' · '.$class->levelName()]) : __('Secondary :class: :name missed this lesson.', ['class' => $class->subject.' · '.$class->levelName(), 'name' => $m->student?->name])" />
<form method="POST" action="{{ route('makeup.secondary.update', $m->id) }}">
  @csrf
  @method('PUT')
<div class="row g-4 tb-form-layout">
  <div class="col-lg-8">
    <div class="card">
      <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-regular fa-calendar-plus"></i>{{ __('Arrange make-up') }}</h2></div>
      <div class="card-body">
        <div class="mb-3">
          @foreach ($m->plans() as $key => $label)
            <div class="form-check">
              <input class="form-check-input" type="radio" name="plan" id="plan_{{ $key }}" value="{{ $key }}" @checked($plan === $key)>
              <label class="form-check-label" for="plan_{{ $key }}">{{ __($label) }}@if ($key === 'none') ({{ __('deduct RM:amount', ['amount' => number_format(\App\Support\Commission::lessonPrice($class, $m->missed_date->toDateString()), 2)]) }}{{ $whole ? ' '.__('per student') : '' }})@endif</label>
            </div>
          @endforeach
          @error('plan')<div class="text-danger text-xs">{{ $message }}</div>@enderror
        </div>

        @if ($whole)
          <div class="row g-3" id="when" @if ($plan !== 'makeup') style="display:none" @endif>
            <div class="col-md-6">
              <label class="form-label" for="makeup_date">{{ __('Date') }}</label>
              <input type="date" class="form-control @error('makeup_date') is-invalid @enderror" id="makeup_date" name="makeup_date" min="{{ $m->missed_date->copy()->min(today())->toDateString() }}" value="{{ old('makeup_date', $m->plan === 'makeup' ? $m->makeup_date?->toDateString() : '') }}">
              @error('makeup_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
              <label class="form-label" for="start_time">{{ __('Start') }} <span class="text-xs text-secondary">({{ __(':h hours', ['h' => \App\Models\SecondaryClass::HOURS]) }})</span></label>
              <input type="time" class="form-control @error('start_time') is-invalid @enderror" id="start_time" name="start_time" value="{{ old('start_time', substr($m->start_time ?? $class->start_time, 0, 5)) }}">
              @error('start_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 form-text mt-1">{{ __('All :n students of this lesson come on the new day.', ['n' => $class->studentsOn($m->missed_date)->count()]) }}</div>
          </div>

          <div class="mt-3" id="who" @if ($plan === 'none') style="display:none" @endif>
            <label class="form-label" for="teacher_id">{{ __('Teacher') }}</label>
            <select class="form-select @error('teacher_id') is-invalid @enderror" id="teacher_id" name="teacher_id">
              <option value="">{{ __('-- Select Teacher --') }}</option>
              @foreach ($teachers as $t)
                <option value="{{ $t->id }}" @selected($teacherId == $t->id) data-name="{{ $t->name }}@if ($t->id === $class->teacher_id) ({{ __('class teacher') }})@endif">{{ $t->name }}@if ($t->id === $class->teacher_id) ({{ __('class teacher') }})@endif</option>
              @endforeach
            </select>
            @error('teacher_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text" id="cover-hint" @if ($plan !== 'cover') style="display:none" @endif>{{ __('Cover: same day and time (:when), only the teacher changes.', ['when' => $m->missed_date->format('D d M').' '.$class->timeRange()]) }}</div>
          </div>
        @else
          <div id="join-box" @if ($plan !== 'join') style="display:none" @endif>
            <label class="form-label">{{ __('Class to join (same subject and form, next 4 weeks)') }}</label>
            @error('join')<div class="text-danger text-xs mb-1">{{ $message }}</div>@enderror
            @forelse ($options as $o)
              @php $value = $o['class']->id.'|'.$o['date']->toDateString(); $full = $o['free'] < 1 && ! $o['chosen']; @endphp
              <label class="d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-2 {{ $full ? 'opacity-6 bg-gray-100' : '' }}">
                <input class="form-check-input mt-0" type="radio" name="join" value="{{ $value }}" @checked($chosenJoin === $value) @disabled($full)>
                <span class="text-sm flex-grow-1"><strong>{{ $o['date']->format('D d M') }}</strong> · {{ $o['class']->timeRange() }} · {{ $o['class']->teacher?->name }}</span>
                @if ($full)<span class="badge bg-gradient-danger">{{ __('Full') }}</span>
                @else<span class="text-xs text-secondary">{{ __(':n seat(s) free', ['n' => max($o['free'], 0)]) }}</span>@endif
              </label>
            @empty
              <x-empty :message="__('No other :subject class for :level in the next 4 weeks. Make another class first, or pick No make-up.', ['subject' => $class->subject, 'level' => $class->levelName()])" icon="secondary" />
            @endforelse
          </div>
        @endif

        <div class="mt-3" id="deduct" @if ($plan !== 'none') style="display:none" @endif>
          <label class="form-label" for="apply_month">{{ __('Deduct RM:amount from the bill of', ['amount' => number_format(\App\Support\Commission::lessonPrice($class, $m->missed_date->toDateString()), 2)]) }}</label>
          <input type="month" class="form-control" id="apply_month" name="apply_month" value="{{ old('apply_month', $m->apply_month ?? $m->nextMonth()) }}">
          @if ($whole)<div class="form-text">{{ __('Every student of this lesson (:n) gets it off their bill.', ['n' => $class->studentsOn($m->missed_date)->count()]) }}</div>@endif
        </div>

        <div class="mt-3">
          <label class="form-label" for="note">{{ __('Note') }}</label>
          <input type="text" class="form-control" id="note" name="note" maxlength="255" value="{{ old('note', $m->note) }}">
        </div>

        <div class="mt-4">@include('layouts.partials.class_clash')</div>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card tb-summary-card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Missed lesson') }}</h2></div>
      <div class="card-body">
        <div class="tb-summary text-sm">
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Class') }}</span><strong class="text-end">@include('layouts.partials.class_tag') {{ $class->subject }} · {{ $class->levelName() }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Student') }}</span><strong class="text-end">{{ $whole ? __('Whole class (:n students)', ['n' => $class->studentsOn($m->missed_date)->count()]) : $m->student?->name }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Date') }}</span><strong class="text-end">{{ $m->missed_date->format('l, d M Y') }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Time') }}</span><strong class="text-end">{{ $class->timeRange() }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Teacher') }}</span><strong class="text-end">{{ $class->teacher?->name }}</strong></div>
          <div class="d-flex justify-content-between gap-2"><span>{{ __('Reason') }}</span><span>{{ $m->reasonLabel() }}</span></div>
        </div>
        <p class="text-xs text-secondary mt-3 mb-0">{{ __('Commission goes to the teacher who teaches, for each student who comes.') }}</p>
        <div class="d-flex justify-content-end gap-2 mt-3 border-top pt-3">
          <a href="{{ route('makeup.index', ['type' => 'secondary']) }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
          <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
        </div>
      </div>
    </div>
  </div>
</div>
</form>
@include('makeup._teacher_leave')
@push('scripts')
<script>
  document.querySelectorAll('input[name=plan]').forEach(function (r) {
    r.addEventListener('change', function () {
      var show = function (id, on) { var el = document.getElementById(id); if (el) el.style.display = on ? '' : 'none'; };
      show('when', this.value === 'makeup');
      show('who', this.value === 'cover' || this.value === 'makeup');
      show('cover-hint', this.value === 'cover');
      show('join-box', this.value === 'join');
      show('deduct', this.value === 'none');
      leaveMode();
    });
  });
  // Teachers on leave at the lesson's date and time are greyed out.
  function leaveMode() {
    var date = document.getElementById('makeup_date'), start = document.getElementById('start_time');
    if (! date) return;
    var cover = document.getElementById('plan_cover').checked;
    var day = cover ? @json($m->missed_date->toDateString()) : date.value, from = cover ? @json(substr($class->start_time, 0, 5)) : start.value;
    var to = cover ? @json(substr($class->end_time, 0, 5)) : (from ? ('0' + (+from.slice(0, 2) + {{ \App\Models\SecondaryClass::HOURS }})).slice(-2) + from.slice(2) : '');
    document.querySelectorAll('#teacher_id option[data-name]').forEach(function (o) {
      o.disabled = tbOnLeave(o.value, day, from, to);
      o.textContent = o.dataset.name + (o.disabled ? ' — ' + @json(__('On leave')) : '');
    });
  }
  ['makeup_date', 'start_time'].forEach(function (id) { var el = document.getElementById(id); if (el) el.addEventListener('change', leaveMode); });
  leaveMode();
</script>
@endpush
@endsection
