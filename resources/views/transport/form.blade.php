@extends('layouts.app')

@section('title', __('Transport assignment'))

@section('body')
@php
  $a = $assignment;
  $selected = old('person', $a->driver_id ? 'd'.$a->driver_id : ($a->teacher_id ? 't'.$a->teacher_id : null));
  $days = array_map('intval', old('days', $a->days ?? []));
  $picked = array_map('intval', old('student_ids', $a->student_id ? [$a->student_id] : []));
@endphp
<x-page-header :title="$a->exists ? __('Edit transport assignment') : __('Add transport assignment')" :subtitle="__('Who picks up which students from which school, and on which days.')" />
    <form method="POST" action="{{ $a->exists ? route('transport.update', $a) : route('transport.store') }}">
      @csrf
      @if ($a->exists) @method('PUT') @endif
      <x-form-layout :title="__('Transport assignment')" icon="transport" :back="route('transport.index')"
        :summary="[__('School (pickup place)') => 'school_id', __('Driver') => 'person', __('Pickup time') => 'pickup_time', __('Students') => 'student_ids']">
      <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label" for="school_id">{{ __('School (pickup place)') }}</label>
        <select class="form-select" id="school_id" name="school_id" data-school-filter>
          <option value="">{{ __('The student\'s school') }}</option>
          @foreach ($schools as $sc)
            <option value="{{ $sc->id }}" @selected((string) old('school_id', $a->school_id) === (string) $sc->id)>{{ $sc->name }}</option>
          @endforeach
        </select>
        <div class="form-text">{{ __('Choosing a school also shows only its students below.') }}</div>
      </div>
      <div class="w-100 m-0"></div>
      @if ($a->exists)
        <div class="col-md-4">
          <label class="form-label" for="student_id">{{ __('Student') }} *</label>
          <select class="form-select" id="student_id" name="student_id" required>
            @foreach ($students as $s)
              <option value="{{ $s->id }}" data-school="{{ $s->school_id }}" @selected((string) old('student_id', $a->student_id) === (string) $s->id)>{{ $s->name }}@unless ($s->transport) ({{ __('no transport') }})@endunless</option>
            @endforeach
          </select>
        </div>
      @else
        <div class="col-12">
          <label class="form-label">{{ __('Students') }} * <span class="text-xs text-secondary font-weight-normal">{{ __('Tick every student this driver takes. No limit.') }}</span></label>
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <input type="search" class="form-control form-control-sm" placeholder="{{ __('Search...') }}" data-student-filter style="max-width:18rem">
            <button type="button" class="btn btn-sm btn-outline-primary mb-0" data-tick-shown>{{ __('Tick all shown') }}</button>
            <span class="text-xs text-secondary" data-school-count data-label="{{ __(':count student(s) at this school') }}"></span>
          </div>
          <div class="border rounded-3 p-2" style="max-height:220px;overflow-y:auto">
            @foreach ($students->sortByDesc('transport') as $s)
              <label class="d-inline-block text-sm me-3 mb-1" style="min-width:12rem" data-student-name="{{ strtolower($s->name) }}" data-school="{{ $s->school_id }}">
                <input type="checkbox" name="student_ids[]" value="{{ $s->id }}" @checked(in_array($s->id, $picked, true))> {{ $s->name }}@unless ($s->transport) <span class="text-xs text-secondary">({{ __('no transport') }})</span>@endunless
              </label>
            @endforeach
          </div>
          @error('student_ids')<div class="text-danger text-sm mt-1">@foreach ($errors->get('student_ids') as $m)<div>{{ $m }}</div>@endforeach</div>@enderror
        </div>
      @endif
      <div class="col-md-4">
        <label class="form-label" for="person">{{ __('Driver / teacher') }} *</label>
        <select class="form-select" id="person" name="person" required>
          <option value="">{{ __('-- Select --') }}</option>
          @include('transport._person_options')
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="pickup_time">{{ __('Pickup time') }}</label>
        <input type="time" class="form-control" id="pickup_time" name="pickup_time" value="{{ old('pickup_time', $a->pickup_time ? substr($a->pickup_time, 0, 5) : '') }}">
        <div class="form-text">{{ __('Empty = the school\'s preset time.') }}</div>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="week_start">{{ __('Only the week of') }}</label>
        <input type="date" class="form-control" id="week_start" name="week_start" value="{{ old('week_start', $a->week_start?->toDateString()) }}">
        <div class="form-text">{{ __('Empty = every week.') }}</div>
      </div>
      <div class="col-md-12">
        <label class="form-label">{{ __('Days') }} *</label><br>
        @foreach (\App\Models\OneToOneClass::DAYS as $num => $name)
          <label class="me-3 text-sm"><input type="checkbox" name="days[]" value="{{ $num }}" @checked(in_array($num, $days, true))> {{ __($name) }}</label>
        @endforeach
      </div>
      <div class="col-md-12">
        <label class="form-label" for="note">{{ __('Note') }}</label>
        <input type="text" class="form-control" id="note" name="note" maxlength="255" value="{{ old('note', $a->note) }}">
      </div>
      </div>
      </x-form-layout>
    </form>
@push('scripts')
<script>
  (function () {
    var box = document.querySelector('[data-student-filter]');
    var school = document.querySelector('[data-school-filter]');
    var count = document.querySelector('[data-school-count]');
    var labels = document.querySelectorAll('label[data-student-name]');
    function apply() {
      var q = box ? box.value.toLowerCase() : '';
      var sc = school ? school.value : '';
      var atSchool = 0;
      // Ticked students always stay visible, so a school change never hides a choice.
      labels.forEach(function (l) {
        var cb = l.querySelector('input');
        var mine = !sc || l.dataset.school === sc;
        if (sc && mine) atSchool++;
        // The label has Bootstrap d-inline-block (display:inline-block !important), so a plain
        // style.display = 'none' loses to it. Hide with !important so it always wins.
        var show = cb.checked || (mine && l.dataset.studentName.indexOf(q) !== -1);
        if (show) { l.style.removeProperty('display'); l.removeAttribute('data-hidden'); }
        else { l.style.setProperty('display', 'none', 'important'); l.setAttribute('data-hidden', '1'); }
      });
      if (count) count.textContent = sc ? count.dataset.label.replace(':count', atSchool) : '';
      // Edit page: one student select, keep the current choice. Options are taken out and put
      // back (not just hidden), because Safari / iPad ignore hidden on <option>.
      if (one) {
        var keep = one.value;
        one.innerHTML = '';
        allOptions.forEach(function (o) {
          if (!sc || o.dataset.school === sc || o.value === keep) one.appendChild(o);
        });
        one.value = keep;
      }
    }
    var one = document.getElementById('student_id');
    var allOptions = one ? Array.prototype.slice.call(one.options) : [];
    if (box) box.addEventListener('input', apply);
    if (school) {
      school.addEventListener('change', apply);
      school.addEventListener('input', apply);
      // In case a plugin (select2) ever wraps the select: it only fires jQuery's change.
      if (window.jQuery) jQuery(school).on('change select2:select select2:clear', apply);
    }
    // Back button / restored form: the browser may refill the select after load.
    window.addEventListener('pageshow', apply);
    var tick = document.querySelector('[data-tick-shown]');
    if (tick) tick.addEventListener('click', function () {
      labels.forEach(function (l) { if (!l.hasAttribute('data-hidden')) l.querySelector('input').checked = true; });
    });
    apply();
  })();
</script>
@endpush
@endsection
