{{-- Upcoming 1-to-1 and secondary sessions. Expects $sessions from OneToOneClass::upcomingSessions(); optional $showTeacher. --}}
@php $showTeacher = $showTeacher ?? false; @endphp
@forelse ($sessions->groupBy(fn ($s) => $s['date']->format('Y-m-d')) as $date => $daySessions)
  @php $d = \Carbon\Carbon::parse($date); @endphp
  <p class="text-xs text-uppercase font-weight-bolder mb-2 {{ $loop->first ? '' : 'mt-3' }} {{ $d->isToday() ? 'text-primary' : 'text-secondary' }}">
    {{ $d->isToday() ? __('Today') : ($d->isTomorrow() ? __('Tomorrow') : __($d->format('l'))) }} · {{ $d->format('d M') }}
  </p>
  @foreach ($daySessions as $s)
    <div class="tb-slot {{ $d->isToday() ? 'tb-today' : '' }}">
      <span class="tb-slot-time">{{ $s['class']->timeRange() }}</span>
      @include('layouts.partials.class_tag', ['class' => $s['class']])@include('layouts.partials.makeup_tag', ['makeup' => $s['makeup'] ?? null])
      @if ($s['class'] instanceof \App\Models\SecondaryClass){{ $s['class']->subject }} · {{ $s['class']->levelName() }}@else{{ $s['class']->student?->displayName() }} · {{ $s['class']->subject }}@endif
      @if (! empty($s['leave']))<span class="d-block text-xs text-warning"><i class="fa-solid fa-plane-departure me-1"></i>{{ __('Student on leave') }}@if ($s['leave']->note) · {{ $s['leave']->note }}@endif</span>@endif
      @if (! empty($s['leave_names']) && $s['leave_names']->isNotEmpty())<span class="d-block text-xs text-warning"><i class="fa-solid fa-plane-departure me-1"></i>{{ __('On leave') }}: {{ $s['leave_names']->implode(', ') }}</span>@endif
      @if ($showTeacher)<span class="d-block text-xs text-secondary"><i class="fa-solid fa-user me-1"></i>{{ $s['class']->teacher?->name }}</span>@endif
    </div>
  @endforeach
@empty
  <p class="text-sm text-secondary mb-0">{{ __('No upcoming classes.') }}</p>
@endforelse
