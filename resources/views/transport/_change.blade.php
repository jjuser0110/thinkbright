{{--
  Today-only change form. $action = where to post, $ids = assignment ids for a whole trip (empty for one
  student), $r = the student's row (null for a trip). Needs $date, $drivers, $teachers.
--}}
@php
  $adj = $r['adjustment'] ?? null;
  $selected = $adj ? ($adj->driver_id ? 'd'.$adj->driver_id : ($adj->teacher_id ? 't'.$adj->teacher_id : null)) : null;
@endphp
<form method="POST" action="{{ $action }}" class="row g-2 align-items-end bg-gray-100 rounded-3 p-2 mt-1 mx-0">
  @csrf
  <input type="hidden" name="date" value="{{ $date->toDateString() }}">
  @foreach ($ids as $id)<input type="hidden" name="assignments[]" value="{{ $id }}">@endforeach
  <div class="col-12 text-xs font-weight-bold">{{ __('Only for :date', ['date' => $date->format('d M Y')]) }}{{ $r ? '' : ' · '.__('all students of this trip') }}</div>
  <div class="col-sm-3">
    <label class="form-label text-xs mb-1">{{ __('New pickup time') }}</label>
    <input type="time" name="pickup_time" class="form-control form-control-sm" value="{{ $adj?->pickup_time ? substr($adj->pickup_time, 0, 5) : '' }}">
  </div>
  <div class="col-sm-3">
    <label class="form-label text-xs mb-1">{{ __('Picked up by') }}</label>
    <select name="person" class="form-select form-select-sm">
      <option value="">{{ __('Same person') }}</option>
      @include('transport._person_options', ['selected' => $selected])
    </select>
  </div>
  <div class="col-sm-3">
    <label class="form-label text-xs mb-1">{{ __('Reason') }}</label>
    <input type="text" name="note" maxlength="255" class="form-control form-control-sm" value="{{ $adj?->note }}" placeholder="{{ __('e.g. sports day') }}">
  </div>
  <div class="col-sm-3">
    <label class="text-xs mb-1 d-block"><input type="checkbox" name="cancelled" value="1" @checked($adj?->cancelled)> {{ __('No pickup today') }}</label>
    <button class="btn btn-sm bg-gradient-primary mb-0">{{ __('Save change') }}</button>
  </div>
</form>
