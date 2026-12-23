{{--
  Teacher's recent lessons with attendance. One tap marks (or changes) a 1-to-1 lesson; "Note"
  opens the full page. Make-up / cover lessons the teacher taught are listed too.
  Expects $recent from ClassSessions::recentFor() and, optionally, $recentMakeups.
--}}
@php
  $recentMakeups = $recentMakeups ?? collect();
  $colors = \App\Models\ClassAttendance::COLORS;
  $statuses = \App\Models\ClassAttendance::STATUSES;
  $rows = $recent->map(fn ($s) => ['type' => 'class', 'date' => $s['date'], 'time' => $s['class']->start_time, 's' => $s])
      ->concat($recentMakeups->map(fn ($m) => ['type' => 'makeup', 'date' => $m->makeup_date, 'time' => $m->start_time, 'm' => $m]))
      // To-do list: today's lessons (marked ones stay, to fix a mistake) and past lessons not marked yet.
      ->filter(fn ($r) => $r['date']->isToday() || ($r['type'] === 'class' ? $r['s']['marked']->isEmpty() : $r['m']->status === 'scheduled'))
      ->sortByDesc(fn ($r) => $r['date']->format('Y-m-d').' '.$r['time'])->values();
  $todo = $recent->filter(fn ($s) => $s['marked']->isEmpty())->count() + $recentMakeups->where('status', 'scheduled')->count();
  $back = request()->fullUrl();
@endphp
<div class="card h-100">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <h6 class="tb-card-title">{{ __('Attendance to mark') }}</h6>
    @if ($todo)
      <span class="badge bg-gradient-warning">{{ __(':count not marked', ['count' => $todo]) }}</span>
    @endif
  </div>
  <div class="card-body pt-2" style="max-height:340px;overflow-y:auto">
    @forelse ($rows as $r)
      @php $d = $r['date']; @endphp
      <div class="d-flex flex-wrap justify-content-between align-items-center py-2 border-bottom gap-2">
        @if ($r['type'] === 'class')
          @php
            $s = $r['s'];
            $url = route('attendance.take', [\App\Support\ClassSessions::typeOf($s['class']), $s['class']->id, $d->format('Y-m-d')]).'?back='.urlencode($back);
            $mark = $s['marked']->first();
          @endphp
          <div class="text-sm">
            <span class="text-xs text-uppercase font-weight-bold {{ $d->isToday() ? 'text-primary' : 'text-secondary' }}">{{ $d->isToday() ? __('Today') : __($d->format('l')).' · '.$d->format('d M') }}</span>
            <span class="text-xs text-secondary">{{ $s['class']->timeRange() }}</span><br>
            @include('layouts.partials.class_tag', ['class' => $s['class']])@include('layouts.partials.makeup_tag', ['makeup' => $s['makeup'] ?? null])
            {{ $s['class'] instanceof \App\Models\SecondaryClass ? $s['class']->subject.' · '.$s['class']->levelName() : $s['class']->subject.' · '.$s['class']->student?->name }}
          </div>
          @if ($s['class']->student_id || $s['class'] instanceof \App\Models\SecondaryClass)
            @include('attendance._quick', ['class' => $s['class'], 'date' => $d, 'mark' => $mark, 'back' => $back])
          @elseif ($mark)
            <a href="{{ $url }}" title="{{ __('Change') }}"><span class="badge bg-gradient-{{ $colors[$mark->status] ?? 'secondary' }}">{{ __($statuses[$mark->status] ?? $mark->status) }}</span></a>
          @endif
        @else
          @php $m = $r['m']; @endphp
          <div class="text-sm">
            <span class="text-xs text-uppercase font-weight-bold {{ $d->isToday() ? 'text-primary' : 'text-secondary' }}">{{ $d->isToday() ? __('Today') : __($d->format('l')).' · '.$d->format('d M') }}</span>
            <span class="text-xs text-secondary">{{ $m->timeRange() }}</span>
            <span class="tb-pill tb-pill-mu-scheduled ms-1">{{ $m->plan === 'cover' ? __('Cover') : __('Make-up') }}</span><br>
            {{ $m->oneToOneClass?->subject }} ({{ $m->student?->name }})
          </div>
          @if ($m->status === 'scheduled')
            <form method="POST" action="{{ route('makeup.attend', $m->id) }}" class="d-flex gap-1">
              @csrf
              <button type="submit" name="attendance" value="present" class="btn btn-sm bg-gradient-success mb-0 py-1 px-2">{{ __('Attended') }}</button>
              <button type="submit" name="attendance" value="absent" class="btn btn-sm bg-gradient-danger mb-0 py-1 px-2">{{ __('Absent') }}</button>
            </form>
          @else
            <span class="badge bg-gradient-{{ $m->attendance === 'present' ? 'success' : 'danger' }}">{{ $m->attendance === 'present' ? __('Attended') : __('Absent') }}</span>
          @endif
        @endif
      </div>
    @empty
      <p class="text-sm text-secondary mb-0 py-2">{{ __('All done') }} 🎉 · <a href="{{ route('attendance.index') }}">{{ __('See older lessons in Attendance') }}</a></p>
    @endforelse
  </div>
</div>
