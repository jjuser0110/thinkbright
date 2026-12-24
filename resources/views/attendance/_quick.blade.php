{{--
  One-tap 1-to-1 attendance: four buttons that save straight away and come back to the same list.
  The chosen status is filled in; tap another to change it.
  Expects $class, $date (Carbon), $mark (ClassAttendance or null), $back (url to return to).
--}}
@php
  $colors = \App\Models\ClassAttendance::COLORS;
  $current = $mark?->status === 'late' ? 'present' : $mark?->status;
  $type = \App\Support\ClassSessions::typeOf($class);
  $day = $date->format('Y-m-d');
  // Too old for a teacher: all off. Not started yet: Attended and Absent off.
  $closed = \App\Support\ClassSessions::closedFor(auth()->user(), $date);
  $begun = ! $date->isToday() || \App\Support\ClassSessions::begun($date, $start = \App\Support\ClassSessions::startOn($class, $date));
  // Why buttons are off: shown when the mouse is on them.
  $why = $closed ? __('Only the admin can change this') : ($begun ? null : __('Attended / Absent from :time', ['time' => substr($start, 0, 5)]));
  $anchor = 'att-'.$class->id.'-'.$day;
@endphp
@if ($class->student_id)
  @php $attIcons = ['present' => 'fa-check', 'absent' => 'fa-xmark', 'leave' => 'fa-calendar-minus', 'cancelled' => 'fa-ban']; @endphp
  <div class="d-inline-flex flex-wrap gap-2 align-items-center">
    <form method="POST" action="{{ route('attendance.save', [$type, $class->id, $day]) }}" class="tb-att-seg" id="{{ $anchor }}" role="group" aria-label="{{ __('Status') }}" @if ($why) title="{{ $why }}" @endif>
      @csrf
      <input type="hidden" name="back" value="{{ $back }}#{{ $anchor }}">
      @foreach (\App\Models\ClassAttendance::STATUSES as $st => $label)
        <button type="submit" name="status[{{ $class->student_id }}]" value="{{ $st }}"
          class="btn mb-0 tb-att-{{ $st }} {{ $current === $st ? 'active bg-gradient-'.$colors[$st] : 'btn-outline-'.$colors[$st] }}"
          @if ($current === $st) aria-pressed="true" @endif @disabled($closed || (! $begun && in_array($st, ['present', 'absent'], true)))><i class="fa-solid {{ $attIcons[$st] }}" aria-hidden="true"></i>{{ __($label) }}</button>
      @endforeach
    </form>
  </div>
@else
  {{-- A group class: the whole list on its own page. --}}
  <a href="{{ route('attendance.take', [$type, $class->id, $day]) }}?back={{ urlencode($back) }}" class="btn btn-sm {{ $mark ? 'btn-outline-success' : 'btn-primary' }} mb-0" id="{{ $anchor }}" @if ($why) title="{{ $why }}" @endif><i class="fa-solid {{ $mark ? 'fa-check' : 'fa-clipboard-check' }} me-1"></i>{{ $closed ? __('View') : ($mark ? __('Marked · change') : __('Take attendance')) }}</a>
@endif
