{{-- Dated 1-to-1 lessons of one week. Expects $rows (WeekTimetable rows) and optional $showTeacher. --}}
@php
  $byDay = collect($rows)->groupBy('date');
  $clashes = ($showClashes ?? false) ? \App\Support\WeekTimetable::clashes($rows) : [];
@endphp
@if ($byDay->isEmpty())
  <p class="text-sm text-secondary mb-0">{{ __('No classes this week.') }}</p>
@else
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <tbody>
        @foreach ($byDay as $date => $lessons)
          @foreach ($lessons as $i => $r)
            <tr>
              @if ($i === 0)<td rowspan="{{ $lessons->count() }}" class="text-sm text-nowrap"><strong>{{ \Carbon\Carbon::parse($date)->translatedFormat('D d M') }}</strong></td>@endif
              <td class="text-sm text-nowrap">{{ $r['start'] }}–{{ $r['end'] }}</td>
              <td class="text-sm">{{ $r['subject'] }} · {{ $r['student'] }}</td>
              @if ($showTeacher ?? true)<td class="text-sm">{{ $r['teacher'] }}</td>@endif
              <td class="text-xs">
                @if ($r['kind'] === 'cover')<span class="badge bg-gradient-info">{{ __('Cover teacher') }}</span>
                @elseif ($r['kind'] === 'makeup')<span class="badge bg-gradient-primary">{{ __('Make-up') }}</span>
                @elseif ($r['kind'] === 'leave')<span class="badge bg-gradient-secondary">{{ __('On leave') }}</span>@endif
                @if (isset($clashes[\App\Support\WeekTimetable::key($r)]))<span class="badge bg-gradient-warning">{{ __('Time clash') }}</span>@endif
              </td>
            </tr>
          @endforeach
        @endforeach
      </tbody>
    </table>
  </div>
@endif
