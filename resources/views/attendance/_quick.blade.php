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
  @php $attIcons = ['present' => 'fa-check', 'absent' => 'fa-xmark', 'leave' => 'fa-calendar-minus', 'cancelled' => 'fa-ban']; @endphp
  <div class="d-inline-flex flex-wrap gap-2 align-items-center">
    <form method="POST" action="{{ route('attendance.save', [$type, $class->id, $day]) }}" class="tb-att-seg" id="{{ $anchor }}" role="group" aria-label="{{ __('Status') }}">
      @csrf
      <input type="hidden" name="back" value="{{ $back }}#{{ $anchor }}">
      @foreach (\App\Models\ClassAttendance::STATUSES as $st => $label)
        <button type="submit" name="status[{{ $class->student_id }}]" value="{{ $st }}"
          class="btn mb-0 tb-att-{{ $st }} {{ $current === $st ? 'active bg-gradient-'.$colors[$st] : 'btn-outline-'.$colors[$st] }}"
          @if ($current === $st) aria-pressed="true" @endif><i class="fa-solid {{ $attIcons[$st] }}" aria-hidden="true"></i>{{ __($label) }}</button>
      @endforeach
    </form>
    <a href="{{ route('attendance.take', [$type, $class->id, $day]) }}?back={{ urlencode($back) }}" class="text-xs text-secondary" title="{{ __('Add a note') }}"><i class="fa-regular fa-note-sticky me-1"></i>{{ $mark?->note ? __('Note').' ✓' : __('Note') }}</a>
  </div>
@else
  {{-- A group class: the whole list on its own page. --}}
  <a href="{{ route('attendance.take', [$type, $class->id, $day]) }}?back={{ urlencode($back) }}" class="btn btn-sm {{ $mark ? 'btn-outline-success' : 'btn-primary' }} mb-0" id="{{ $anchor }}"><i class="fa-solid {{ $mark ? 'fa-check' : 'fa-clipboard-check' }} me-1"></i>{{ $mark ? __('Marked · change') : __('Take attendance') }}</a>
@endif
