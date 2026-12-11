{{--
  One-tap 1-to-1 attendance: four buttons that save straight away and come back to the same list.
  The chosen status is filled in; tap another to change it. "Note" opens the full page.
  Expects $class, $date (Carbon), $mark (ClassAttendance or null), $back (url to return to).
--}}
@php
  $colors = \App\Models\ClassAttendance::COLORS;
  $current = $mark?->status === 'late' ? 'present' : $mark?->status;
  $type = \App\Support\ClassSessions::typeOf($class);
  $day = $date->format('Y-m-d');
  $anchor = 'att-'.$class->id.'-'.$day;
@endphp
@if ($class->student_id)
  <form method="POST" action="{{ route('attendance.save', [$type, $class->id, $day]) }}" class="d-inline-flex flex-wrap gap-1 align-items-center" id="{{ $anchor }}">
    @csrf
    <input type="hidden" name="back" value="{{ $back }}#{{ $anchor }}">
    @foreach (\App\Models\ClassAttendance::STATUSES as $st => $label)
      <button type="submit" name="status[{{ $class->student_id }}]" value="{{ $st }}"
        class="btn btn-sm mb-0 py-1 px-2 {{ $current === $st ? 'bg-gradient-'.$colors[$st] : 'btn-outline-'.$colors[$st] }}"
        @if ($current === $st) aria-pressed="true" @endif>{{ __($label) }}</button>
    @endforeach
    <a href="{{ route('attendance.take', [$type, $class->id, $day]) }}?back={{ urlencode($back) }}" class="text-xs text-secondary ms-1" title="{{ __('Add a note') }}">{{ $mark?->note ? __('Note').' ✓' : __('Note') }}</a>
  </form>
@endif
