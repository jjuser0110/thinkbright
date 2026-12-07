{{-- Teacher's recent sessions with attendance status. Expects $recent from ClassSessions::recentFor(). --}}
@php $todo = $recent->filter(fn ($s) => $s['marked']->isEmpty())->count(); @endphp
<div class="card h-100">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <h6 class="mb-0">{{ __('Attendance') }}</h6>
    @if ($todo)
      <span class="badge bg-gradient-warning">{{ __(':count not marked', ['count' => $todo]) }}</span>
    @endif
  </div>
  <div class="card-body pt-2" style="max-height:340px;overflow-y:auto">
    @forelse ($recent as $s)
      @php
        $d = $s['date'];
        $url = route('attendance.take', [\App\Support\ClassSessions::typeOf($s['class']), $s['class']->id, $d->format('Y-m-d')]).'?back='.urlencode(request()->fullUrl());
        $came = $s['marked']->whereIn('status', \App\Models\ClassAttendance::ATTENDED)->count();
      @endphp
      <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
        <div class="text-sm">
          <span class="text-xs text-uppercase font-weight-bold {{ $d->isToday() ? 'text-primary' : 'text-secondary' }}">{{ $d->isToday() ? __('Today') : __($d->format('l')).' · '.$d->format('d M') }}</span>
          <span class="text-xs text-secondary">{{ $s['class']->timeRange() }}</span><br>
          {{ \App\Support\ClassSessions::title($s['class']) }}
        </div>
        @if ($s['marked']->isEmpty())
          <a href="{{ $url }}" class="btn btn-sm bg-gradient-primary mb-0 text-nowrap">{{ __('Take attendance') }}</a>
        @else
          <a href="{{ $url }}" class="text-sm text-success text-nowrap"><i class="fa-solid fa-check me-1"></i>{{ $came }}/{{ $s['marked']->count() }}</a>
        @endif
      </div>
    @empty
      <p class="text-sm text-secondary mb-0">{{ __('No classes in the last 7 days.') }}</p>
    @endforelse
  </div>
</div>
