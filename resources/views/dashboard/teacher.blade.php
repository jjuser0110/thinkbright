@extends('layouts.app')

@section('title', __('Dashboard'))

@section('body')
<p class="text-sm text-secondary mb-2">{{ __('Welcome back') }}, <strong class="text-dark">{{ auth()->user()->name }}</strong></p>
<div class="row g-3 mb-4">
  @foreach ([
    ['fa-chalkboard-user', __('My 1-to-1 classes'), $classCount, route('my_classes.index')],
    ['fa-sack-dollar', __('Commission this month'), 'RM '.number_format($commission, 2), route('my_classes.index')],
    ['fa-person-walking-luggage', __('Pending leave'), $pendingLeave, route('my_leave.index')],
  ] as [$icon, $label, $value, $link])
    <div class="col-12 col-md-4">
      <a href="{{ $link }}" class="card h-100 text-decoration-none"><div class="card-body p-3">
        <p class="text-xs mb-1 text-secondary text-uppercase font-weight-bold"><i class="fa-solid {{ $icon }} me-1"></i>{{ $label }}</p>
        <h5 class="font-weight-bolder mb-0 text-dark">{{ $value }}</h5>
      </div></a>
    </div>
  @endforeach
</div>

<div class="mb-4">@include('attendance._recent', ['recent' => $recent, 'recentMakeups' => $recentMakeups])</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="mb-0">{{ __('Upcoming 1-to-1 classes') }}</h6>
        <a href="{{ route('my_classes.index') }}" class="text-sm">{{ __('My classes') }}</a>
      </div>
      <div class="card-body">
        @include('makeup._teacher_list')
        @include('my_classes._upcoming', ['sessions' => $sessions])
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h6 class="mb-0">{{ __('My leave') }}</h6>
      <a href="{{ route('my_leave.index') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Apply leave') }}</a>
    </div>
    @include('my_leave._balances')
    <div class="mt-4">
      @include('dashboard._today_timetable')
    </div>
  </div>
</div>
@endsection
