@extends('layouts.app')

@section('title', __('Dashboard'))

{{-- Every card: same header (title · date, link on the right) and a body that scrolls when long. --}}
@push('styles')
<style>
  .tb-dash .card-body { max-height: 340px; overflow-y: auto; }
  .tb-dash .tb-sub { font-size: .65rem; text-transform: uppercase; letter-spacing: .02em; color: #8392ab; font-weight: 700; margin: .75rem 0 .35rem; }
  .tb-dash .tb-sub:first-child { margin-top: 0; }
  .tb-dash .tb-row { display: flex; justify-content: space-between; align-items: center; gap: .5rem; font-size: .85rem; padding: .3rem 0; border-bottom: 1px solid #f0f2f5; }
</style>
@endpush

@section('body')
<x-page-header :title="__('Dashboard')" :subtitle="__(now()->format('l')).', '.now()->format('d M Y')" />

{{-- 0. Needs attention: only items with something waiting, each one click from the page that settles it. --}}
@php
  $leaveWaiting = \App\Models\LeaveApplication::where('status', 'pending')->count();
  $attention = array_filter([
    $leaveWaiting ? [route('leave.index'), 'fa-plane-departure', __(':n leave application(s) waiting for approval', ['n' => $leaveWaiting])] : null,
    $waitingMakeups ? [route('makeup.index'), 'fa-rotate', __(':n lesson(s) waiting for make-up', ['n' => $waitingMakeups])] : null,
    (! $lunch['saved'] && now()->isWeekday()) ? [route('lunch.index'), 'fa-utensils', __('Lunch list not saved')] : null,
  ]);
@endphp
@if ($attention)
  <div class="card mb-4">
    <div class="card-body py-3 d-flex flex-wrap gap-2 align-items-center">
      <span class="tb-overline me-1"><i class="fa-solid fa-bell me-1"></i>{{ __('Needs attention') }}</span>
      @foreach ($attention as [$url, $icon, $text])
        <a href="{{ $url }}" class="tb-status tb-status-warning text-decoration-none"><i class="fa-solid {{ $icon }}"></i>{{ $text }}</a>
      @endforeach
    </div>
  </div>
@endif

{{-- 1. Head counts: the same tiles as the Students page (gradient icon, label, number). --}}
<div class="d-flex flex-wrap gap-3 mb-4">
  @foreach ($stats as [$icon, $label, $value, $link])
    {{-- 1-to-1 uses the same icon as on the Students page. --}}
    <x-service-tile :icon="$icon === 'fa-chalkboard-user' ? \App\Support\Ui::icon('one_to_one') : $icon" :label="$label" :value="$value" :href="$link" />
  @endforeach
</div>

{{-- 2. Today --}}
<div class="row g-4 mb-4 tb-dash">
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('Today') }} <span class="text-sm text-secondary font-weight-normal">· {{ now()->format('d/m') }}</span></h6>
        <a href="{{ route('daycare_attendance.index') }}" class="text-sm">{{ __('Attendance') }}</a>
      </div>
      <div class="card-body">
        @foreach ($today as [$icon, $label, $value, $link])
          <div class="tb-row">
            <span><i class="fa-solid {{ $icon }} me-2 text-secondary"></i>{{ $label }}</span>
            @if ($link)<a href="{{ $link }}"><strong>{{ $value }}</strong></a>@else<strong>{{ $value }}</strong>@endif
          </div>
        @endforeach
        @if ($pickups->isNotEmpty())
          <p class="tb-sub">{{ __('Pickups today') }}</p>
          @foreach (\App\Support\TransportList::trips($pickups) as $person => $trips)
            <div class="text-sm mb-1"><strong>{{ $person }}</strong>
              @foreach ($trips as $list)
                @php $first = $list->first(); @endphp
                <span class="d-block text-xs text-secondary">{{ $first['time'] ?? '—' }} · {{ $first['school'] ?? '—' }} · {{ $list->pluck('student')->implode(', ') }} ({{ $list->count() }})</span>
              @endforeach
            </div>
          @endforeach
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('Lunch today') }} <span class="text-sm text-secondary font-weight-normal">· {{ __(':n set(s)', ['n' => $lunch['sets']]) }}</span></h6>
        <a href="{{ route('lunch.index') }}" class="text-sm">{{ $lunch['saved'] ? __('Change') : __('Save list') }}</a>
      </div>
      <div class="card-body">
        @if (! $lunch['saved'])
          <p class="text-xs text-warning mb-2"><i class="fa-solid fa-circle-info me-1"></i>{{ now()->isWeekday() ? __('Not saved yet: this is the usual list.') : __('No lunch on weekends.') }}</p>
        @endif
        <p class="tb-sub">{{ __('Students') }} ({{ $lunch['students']->count() }})</p>
        @forelse ($lunch['students'] as $s)
          <div class="tb-row"><span>{{ $s->name }}</span>@if (isset($s->bath_lunch) && ! $s->bath_lunch)<span class="badge bg-gradient-warning">{{ __('per meal') }}</span>@endif</div>
        @empty
          <p class="text-sm text-secondary mb-0">—</p>
        @endforelse
        <p class="tb-sub">{{ __('Teachers') }} ({{ $lunch['teachers']->count() }})</p>
        <p class="text-sm mb-0">{{ $lunch['teachers']->pluck('name')->implode(', ') ?: '—' }}</p>
        @if ($lunch['extra'])<p class="text-sm mb-0 mt-1">{{ __('Extra') }}: {{ $lunch['extra'] }}</p>@endif
        @if ($lunch['total'])<p class="text-sm mb-0 mt-2"><strong>{{ __('Cost') }}: RM {{ number_format($lunch['total'], 2) }}</strong></p>@endif
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('Leave & make-up') }}</h6>
        <a href="{{ route('leave.index') }}" class="text-sm">{{ __('View all') }}</a>
      </div>
      <div class="card-body">
        <p class="tb-sub">{{ __('Waiting for approval') }}</p>
        @forelse ($pendingLeave as $l)
          <div class="tb-row align-items-start">
            <div>
              <strong>{{ $l->user->name }}</strong> · {{ $l->typeLabel() }}<br>
              <span class="text-xs text-secondary">{{ $l->dateRange() }} ({{ rtrim(rtrim((string) $l->days, '0'), '.') }} {{ __('day(s)') }})</span>
              <br><span class="text-xs {{ $l->lessonCount ? 'text-warning' : 'text-secondary' }}">{{ __(':n 1-to-1 lesson(s) affected', ['n' => $l->lessonCount]) }}</span>
              @if ($l->mc_path) · <a href="{{ route('my_leave.mc', $l) }}" target="_blank" class="text-xs">{{ __('View MC') }}</a>@endif
            </div>
            <form method="POST" class="d-flex gap-1 flex-shrink-0">
              @csrf
              <button type="submit" formaction="{{ route('leave.approve', $l) }}" class="btn btn-sm bg-gradient-success mb-0 py-1 px-2" title="{{ __('Approve') }}"><i class="fa-solid fa-check"></i></button>
              <button type="submit" formaction="{{ route('leave.reject', $l) }}" class="btn btn-sm bg-gradient-danger mb-0 py-1 px-2" title="{{ __('Reject') }}"><i class="fa-solid fa-xmark"></i></button>
            </form>
          </div>
        @empty
          <p class="text-sm text-secondary mb-0"><i class="fa-solid fa-check text-success me-1"></i>{{ __('No pending applications.') }}</p>
        @endforelse

        @if ($onLeaveToday->isNotEmpty())
          <p class="tb-sub">{{ __('On leave today') }}</p>
          @foreach ($onLeaveToday as $l)
            <div class="mb-2">
              <span class="badge bg-gradient-info">{{ $l->user->name }}</span>
              @forelse ($leaveLessons[$l->user_id] ?? [] as $row)
                @php $c = $row['class']; $m = $row['makeup']; @endphp
                <div class="tb-row">
                  <span>{{ substr($c->start_time, 0, 5) }} {{ $c->student?->name }} <span class="text-xs text-secondary">({{ $c->subject }})</span></span>
                  @if ($m && $m->status !== 'waiting')
                    <a href="{{ route('makeup.edit', $m) }}" class="tb-pill tb-pill-mu-{{ $m->status }} text-nowrap">
                      {{ $m->plan === 'none' ? __('Cancelled') : ($m->plan === 'cover' ? __('Cover').': ' : __('Make-up').': '.$m->makeup_date->format('d M').' ').$m->teacher?->name }}
                    </a>
                  @elseif ($m)
                    <a href="{{ route('makeup.edit', $m) }}" class="btn btn-sm bg-gradient-primary mb-0 py-1 px-2">{{ __('Arrange') }}</a>
                  @endif
                </div>
              @empty
                <span class="text-xs text-secondary ms-1">{{ __('No 1-to-1 lessons today') }}</span>
              @endforelse
            </div>
          @endforeach
        @endif

        @if ($studentLeaves->isNotEmpty())
          <p class="tb-sub">{{ __('Student leave (from parents)') }}</p>
          @foreach ($studentLeaves as $sl)
            <div class="tb-row align-items-start">
              <div><a href="{{ route('student.show', $sl->student_id) }}">{{ $sl->student?->name }}</a> · {{ $sl->dateRange() }}@if ($sl->coversLabel()) <span class="badge bg-light text-dark ms-1">{{ $sl->coversLabel() }}</span>@endif<br><span class="text-xs text-secondary">{{ $sl->reason }}</span></div>
            </div>
          @endforeach
        @endif

        @if ($waitingMakeups)
          <p class="tb-sub">{{ __('Make-up') }}</p>
          <a href="{{ route('makeup.index') }}" class="text-sm">{{ __(':n lesson(s) waiting for make-up', ['n' => $waitingMakeups]) }} →</a>
        @endif
      </div>
    </div>
  </div>
</div>

{{-- 3. Classes and daycare --}}
<div class="row g-4 tb-dash">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('Upcoming 1-to-1 classes') }}</h6>
        <a href="{{ route('one_to_one_timetable') }}" class="text-sm">{{ __('Timetable') }}</a>
      </div>
      <div class="card-body">
        @include('my_classes._upcoming', ['sessions' => $sessions, 'showTeacher' => true])
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    @include('dashboard._today_timetable')
  </div>
</div>
@endsection
