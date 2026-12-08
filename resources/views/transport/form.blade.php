@extends('layouts.app')

@section('title', __('Transport assignment'))

@section('body')
@php
  $a = $assignment;
  $selected = old('person', $a->driver_id ? 'd'.$a->driver_id : ($a->teacher_id ? 't'.$a->teacher_id : null));
  $days = array_map('intval', old('days', $a->days ?? []));
@endphp
<div class="card">
  <div class="card-header pb-0"><h6 class="mb-0">{{ $a->exists ? __('Edit transport assignment') : __('Add transport assignment') }}</h6></div>
  <div class="card-body">
    <form method="POST" action="{{ $a->exists ? route('transport.update', $a) : route('transport.store') }}" class="row g-3">
      @csrf
      @if ($a->exists) @method('PUT') @endif
      <div class="col-md-4">
        <label class="form-label" for="student_id">{{ __('Student') }} *</label>
        <select class="form-select" id="student_id" name="student_id" required>
          <option value="">{{ __('-- Select --') }}</option>
          @foreach ($students as $s)
            <option value="{{ $s->id }}" @selected((string) old('student_id', $a->student_id) === (string) $s->id)>{{ $s->name }}@unless ($s->transport) ({{ __('no transport') }})@endunless</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="school_id">{{ __('School (pickup place)') }}</label>
        <select class="form-select" id="school_id" name="school_id">
          <option value="">{{ __('The student\'s school') }}</option>
          @foreach ($schools as $sc)
            <option value="{{ $sc->id }}" @selected((string) old('school_id', $a->school_id) === (string) $sc->id)>{{ $sc->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="person">{{ __('Driver / teacher') }} *</label>
        <select class="form-select" id="person" name="person" required>
          <option value="">{{ __('-- Select --') }}</option>
          @include('transport._person_options')
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="period">{{ __('Morning / afternoon') }}</label>
        <select class="form-select" id="period" name="period">
          @foreach (\App\Models\TransportAssignment::PERIODS as $key => $label)
            <option value="{{ $key }}" @selected(old('period', $a->period) === $key)>{{ __($label) }}</option>
          @endforeach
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
      <div class="col-12 d-flex gap-2">
        <button class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
        <a href="{{ route('transport.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
      </div>
    </form>
  </div>
</div>
@endsection
