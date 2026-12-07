{{-- A teacher's coming make-up / cover lessons (attendance is taken in the Attendance card on the day). --}}
@if ($makeups->isNotEmpty())
  <p class="text-xs text-uppercase text-secondary font-weight-bold mb-1">{{ __('Make-up / cover lessons') }}</p>
  @foreach ($makeups as $m)
    <div class="text-sm mb-1">
      <span class="tb-pill tb-pill-mu-scheduled me-1">{{ $m->plan === 'cover' ? __('Cover') : __('Make-up') }}</span>
      {{ $m->makeup_date->isToday() ? __('Today') : $m->makeup_date->format('D d M') }} · {{ $m->timeRange() }} · {{ $m->student?->name }} ({{ $m->oneToOneClass?->subject }})
    </div>
  @endforeach
  <hr class="horizontal dark my-2">
@endif
