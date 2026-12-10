{{-- One student's weekly timetable. Expects $week from StudentTimetable::week(). --}}
@php $weekStart ??= \App\Support\WeekTimetable::monday(); @endphp
<div class="table-responsive">
  <table class="table table-bordered tb-timetable mb-0">
    <thead>
      <tr>
        @foreach ($week as $day => $slots)
          @php $date = $weekStart->copy()->addDays($day - 1); @endphp
          <th class="text-center {{ $date->isToday() ? 'tb-today' : '' }}">{{ __(\App\Models\OneToOneClass::DAYS[$day]) }}<span class="d-block text-xs font-weight-normal">{{ $date->format('d M') }}</span></th>
        @endforeach
      </tr>
    </thead>
    <tbody>
      <tr>
        @foreach ($week as $day => $slots)
          <td class="{{ $weekStart->copy()->addDays($day - 1)->isToday() ? 'tb-today' : '' }}">
            @forelse ($slots as $s)
              <div class="tb-slot tb-slot-{{ $s['kind'] }}">
                <span class="tb-slot-time">{{ $s['time'] }}</span>
                <span>{{ $s['title'] }}</span>
                @if ($s['teacher'])<span class="d-block text-xs text-secondary"><i class="fa-solid fa-user me-1"></i>{{ $s['teacher'] }}</span>@endif
              </div>
            @empty
              <span class="text-xs text-secondary">—</span>
            @endforelse
          </td>
        @endforeach
      </tr>
    </tbody>
  </table>
</div>
