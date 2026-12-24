{{-- Why the buttons are off: too old for a teacher, or the lesson has not started. Expects $closed, $begun, $start. --}}
@if ($closed)
  <span class="text-xs text-secondary"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>{{ __('Only the admin can change this') }}</span>
@elseif (! $begun)
  <span class="text-xs text-secondary"><i class="fa-regular fa-clock me-1" aria-hidden="true"></i>{{ __('Attended / Absent from :time', ['time' => substr($start, 0, 5)]) }}</span>
@endif
