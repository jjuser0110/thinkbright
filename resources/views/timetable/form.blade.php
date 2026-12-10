@extends('layouts.app')

@section('title', $slot->exists ? __('Edit timetable slot') : __('Add timetable slot'))



@section('body')
<x-page-header :title="$slot->exists ? __('Edit timetable slot') : __('Add timetable slot')" :back="route('timetable.index')" />
<div class="row">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-body">
        <form method="POST" action="{{ $slot->exists ? route('timetable.update', $slot) : route('timetable.store') }}">
          @csrf
          @if ($slot->exists) @method('PUT') @endif
          <div class="row g-3">
            @include('branch._field', ['record' => $slot, 'class' => 'col-md-12'])
            <div class="col-md-4">
              <label class="form-label tb-required" for="day">{{ __('Day') }}</label>
              <select class="form-select" id="day" name="day" required>
                @foreach (\App\Models\DaycareTimetable::DAYS as $num => $name)
                  <option value="{{ $num }}" @selected(old('day', $slot->day) == $num)>{{ __($name) }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="start_time">{{ __('Start') }}</label>
              <input type="time" class="form-control" id="start_time" name="start_time" value="{{ old('start_time', substr((string) $slot->start_time, 0, 5)) }}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="end_time">{{ __('End') }}</label>
              <input type="time" class="form-control" id="end_time" name="end_time" value="{{ old('end_time', substr((string) $slot->end_time, 0, 5)) }}" required>
            </div>
            <div class="col-md-12">
              <label class="form-label tb-required" for="activity">{{ __('Activity') }}</label>
              <input type="text" class="form-control" id="activity" name="activity" value="{{ old('activity', $slot->activity) }}" placeholder="{{ __('e.g. Lunch, Homework, Nap, Bath') }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="teacher_id">{{ __('Teacher in charge') }}</label>
              <select class="form-select tb-select2" id="teacher_id" name="teacher_id" data-placeholder="{{ __('Type a name...') }}">
                <option value="">{{ __('-- None --') }}</option>
                @foreach ($teachers as $t)
                  <option value="{{ $t->id }}" @selected(old('teacher_id', $slot->teacher_id) == $t->id)>{{ $t->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="remarks">{{ __('Remarks') }}</label>
              <input type="text" class="form-control" id="remarks" name="remarks" value="{{ old('remarks', $slot->remarks) }}">
            </div>
          </div>
          <div class="mt-4">@include('layouts.partials.class_clash')</div>
          <div class="tb-form-actions">
            <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save') }}</button>
            <a href="{{ route('timetable.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
  if (window.jQuery && jQuery.fn.select2) {
    jQuery('#teacher_id').select2({ width: '100%', allowClear: true, placeholder: jQuery('#teacher_id').data('placeholder') });
  }
})();
</script>
@endpush
