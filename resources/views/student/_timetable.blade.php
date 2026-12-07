{{-- One student's weekly timetable. Expects $week from StudentTimetable::week(). --}}
@php $today = now()->dayOfWeekIso; @endphp
<div class="table-responsive">
  <table class="table table-bordered tb-timetable mb-0">
    <thead>
      <tr>
        @foreach ($week as $day => $slots)
          <th class="text-center {{ $day === $today ? 'tb-today' : '' }}">{{ __(\App\Models\OneToOneClass::DAYS[$day]) }}</th>
        @endforeach
      </tr>
    </thead>
    <tbody>
      <tr>
        @foreach ($week as $day => $slots)
          <td class="{{ $day === $today ? 'tb-today' : '' }}">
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
