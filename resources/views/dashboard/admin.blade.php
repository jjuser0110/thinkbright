@extends('layouts.app')

@section('title', __('Dashboard'))

{{-- Every card: same header (title · date, link on the right) and a body that scrolls when long. --}}
@push('styles')
<style>
  .tb-counts .tb-stat { padding-left: .75rem; padding-right: .5rem; }
  .tb-counts .tb-stat-head { gap: .4rem; }
  .tb-counts .tb-stat-label { font-size: .75rem; min-width: 0; }
  @media (min-width: 1200px) and (max-width: 1320px) { .tb-counts .tb-stat-icon { display: none; } }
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
    ($waitingMakeups + $waitingSecondary) ? [route('makeup.index'), 'fa-rotate', __(':n lesson(s) waiting for make-up', ['n' => $waitingMakeups + $waitingSecondary])] : null,
    $daycareToday['left']->isNotEmpty() ? [route('daycare_attendance.index'), 'fa-clipboard-check', __(':n daycare student(s) not marked today', ['n' => $daycareToday['left']->count()])] : null,
    (! $lunch['saved'] && now()->isWeekday()) ? [route('lunch.index'), 'fa-utensils', __('Lunch list not saved')] : null,
    $handOver->isNotEmpty() ? [$handOver->first()['url'], 'fa-user-slash', __(':n class(es) need a new teacher (teacher is inactive)', ['n' => $handOver->count()])] : null,
    $pickupsAway ? [route('transport.daily'), 'fa-bus', __(':n pickup(s) today need another driver (on leave or inactive)', ['n' => $pickupsAway])] : null,
    $notMarked ? [route('attendance.index'), 'fa-user-check', __(':n lesson(s) not marked by teachers (last 7 days)', ['n' => $notMarked])] : null,
  ]);
@endphp
@if ($attention)
  <div class="card mb-4">
    <div class="card-body py-3 d-flex flex-wrap gap-2 align-items-center">
      <span class="tb-overline me-1"><i class="fa-solid fa-bell me-1"></i>{{ __('Needs attention') }}</span>
      @foreach ($attention as [$url, $icon, $text])
        <a href="{{ $url }}" class="tb-status tb-status-warning text-decoration-none text-wrap"><i class="fa-solid {{ $icon }}"></i>{{ $text }}</a>
      @endforeach
    </div>
  </div>
@endif

{{-- 1. How many today; the names are one click away. --}}
<p class="tb-overline mb-2">{{ __('Today') }}</p>
<div class="tb-stats tb-counts">
  @foreach ($stats as [$icon, $label, $value, $link, $sub])
    <x-stat-card :icon="$icon" :label="$label" :value="$value" :href="$link" :sub="$sub" class="tb-tile" />
  @endforeach
</div>

{{-- 2. On leave --}}
<div class="row g-4 mb-4 tb-dash">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('On leave') }} <span class="text-sm text-secondary font-weight-normal">· {{ now()->format('d/m') }}</span></h6>
        <a href="{{ route('daycare_attendance.index') }}" class="text-sm">{{ __('Attendance') }}</a>
      </div>
      <div class="card-body">
        @foreach ($today as [$icon, $label, $value, $link])
          <div class="tb-row">
            <span><i class="fa-solid {{ $icon }} me-2 text-secondary"></i>{{ $label }}</span>
            @if ($link)<a href="{{ $link }}"><strong>{{ $value }}</strong></a>@else<strong>{{ $value }}</strong>@endif
          </div>
        @endforeach
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('Leave & make-up') }}</h6>
        <span class="text-sm"><a href="{{ route('leave.index') }}">{{ __('Teacher leave') }}</a> · <a href="{{ route('makeup.index') }}">{{ __('Make-up') }}</a></span>
      </div>
      <div class="card-body">
        @if ($pendingLeave->isEmpty() && $toArrange->isEmpty())
          <p class="text-sm text-secondary mb-0 text-center py-3">{{ __('Nothing to do 🎉') }}</p>
        @endif
        @if ($pendingLeave->isNotEmpty())
          <p class="tb-sub">{{ __('Waiting for approval') }}</p>
          @foreach ($pendingLeave as $l)
          <div class="tb-row align-items-start">
            <div>
              <strong>{{ $l->user->name }}</strong> · {{ $l->typeLabel() }}<br>
              <span class="text-xs text-secondary">{{ $l->dateRange() }} ({{ rtrim(rtrim((string) $l->days, '0'), '.') }} {{ __('day(s)') }})</span>
              <br><span class="text-xs {{ $l->lessonCount ? 'text-warning' : 'text-secondary' }}">{{ __(':n 1-to-1 lesson(s) affected', ['n' => $l->lessonCount]) }}</span>@if ($l->secondaryCount)<span class="text-xs text-warning"> · {{ __(':n secondary lesson(s) affected', ['n' => $l->secondaryCount]) }}</span>@endif
              @if ($l->mc_path) · <a href="{{ route('my_leave.mc', $l) }}" target="_blank" class="text-xs">{{ __('View MC') }}</a>@endif
            </div>
            <form method="POST" class="d-flex gap-1 flex-shrink-0">
              @csrf
              <button type="submit" formaction="{{ route('leave.approve', $l) }}" class="btn btn-sm bg-gradient-success mb-0 py-1 px-2" title="{{ __('Approve') }}"><i class="fa-solid fa-check"></i></button>
              <button type="submit" formaction="{{ route('leave.reject', $l) }}" class="btn btn-sm bg-gradient-danger mb-0 py-1 px-2" title="{{ __('Reject') }}"><i class="fa-solid fa-xmark"></i></button>
            </form>
          </div>
          @endforeach

        @endif

        @if ($toArrange->isNotEmpty())
          <p class="tb-sub d-flex justify-content-between"><span>{{ __('Make-up to arrange') }} ({{ $waitingMakeups + $waitingSecondary }})</span><a href="{{ route('makeup.index') }}" class="text-xs fw-normal text-capitalize">{{ __('See all') }} →</a></p>
          @foreach ($toArrange as $r)
            <div class="tb-row align-items-start">
              <div>
                @if ($r['today'])<span class="badge bg-gradient-danger me-1">{{ __('Today') }}</span>@endif
                @include('layouts.partials.class_tag', ['class' => $r['class']])@include('makeup._reason_tag', ['reason' => $r['reason']])
                <br><span class="text-sm">{{ $r['who'] }}</span> <span class="text-xs text-secondary">· {{ $r['date']->format('D d M') }} {{ $r['class']->timeRange() }}</span>
              </div>
              <a href="{{ $r['url'] }}" class="btn btn-sm bg-gradient-primary mb-0 py-1 px-2 flex-shrink-0">{{ __('Arrange') }}</a>
            </div>
          @endforeach
        @endif
      </div>
    </div>
  </div>
</div>

{{-- 3. Classes --}}
<div class="row g-4 mb-4 tb-dash">
  <div class="col-12">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('Upcoming classes') }} <span class="text-xs text-secondary fw-normal">· {{ __('next 3 days') }}</span></h6>
        <a href="{{ route('one_to_one_timetable') }}" class="text-sm">{{ __('Timetable') }}</a>
      </div>
      <div class="card-body">
        @include('my_classes._upcoming', ['sessions' => $sessions, 'showTeacher' => true])
      </div>
    </div>
  </div>
</div>
@endsection
