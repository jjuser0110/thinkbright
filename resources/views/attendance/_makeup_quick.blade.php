{{--
  One-tap attendance of a 1-to-1 make-up / cover lesson. Attended: Done, the teacher gets the commission.
  Absent: back to "To arrange" in Make-up Classes. Expects $makeup (MakeupLesson).
--}}
@php
  $closed = \App\Support\ClassSessions::closedFor(auth()->user(), $makeup->makeup_date);
  $begun = \App\Support\ClassSessions::begun($makeup->makeup_date, $makeup->start_time);
  // Why buttons are off: shown when the mouse is on them.
  $why = $closed ? __('Only the admin can change this') : ($begun ? null : __('Attended / Absent from :time', ['time' => substr($makeup->start_time, 0, 5)]));
@endphp
<div class="d-inline-flex flex-wrap gap-2 align-items-center">
<form method="POST" action="{{ route('makeup.attend', $makeup->id) }}" class="tb-att-seg" id="att-mu-{{ $makeup->id }}" role="group" aria-label="{{ __('Status') }}" @if ($why) title="{{ $why }}" @endif>
  @csrf
  @foreach (['present' => 'fa-check', 'absent' => 'fa-xmark'] as $st => $icon)
    @php $colour = \App\Models\ClassAttendance::COLORS[$st]; @endphp
    <button type="submit" name="attendance" value="{{ $st }}"
      class="btn mb-0 tb-att-{{ $st }} {{ $makeup->attendance === $st ? 'active bg-gradient-'.$colour : 'btn-outline-'.$colour }}"
      @if ($makeup->attendance === $st) aria-pressed="true" @endif @disabled($closed || ! $begun)><i class="fa-solid {{ $icon }}" aria-hidden="true"></i>{{ __(\App\Models\ClassAttendance::STATUSES[$st]) }}</button>
  @endforeach
</form>
</div>
