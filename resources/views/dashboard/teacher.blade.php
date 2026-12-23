@extends('layouts.app')

@section('title', __('Dashboard'))

@section('body')
<x-page-header :title="__('Dashboard')" :subtitle="__('Welcome back').', '.auth()->user()->name" />
<div class="tb-stats">
  @foreach ([
    ['fa-chalkboard-user', __('My 1-to-1 classes'), $classCount, route('my_classes.index')],
    ...($secondaryCount ? [[\App\Support\Ui::icon('secondary'), __('My secondary classes'), $secondaryCount, route('my_classes.index').'#secondary']] : []),
    ['fa-sack-dollar', __('Commission this month'), 'RM '.number_format($commission, 2), route('my_classes.index')],
    ['fa-person-walking-luggage', __('Pending leave'), $pendingLeave, route('my_leave.index')],
  ] as [$icon, $label, $value, $link])
    {{-- Same tiles as the admin dashboard and the Students page. --}}
    <x-service-tile :icon="$icon === 'fa-chalkboard-user' ? \App\Support\Ui::icon('one_to_one') : $icon" :label="$label" :value="$value" :href="$link" />
  @endforeach
</div>

<div class="mb-4">@include('attendance._recent', ['recent' => $recent, 'recentMakeups' => $recentMakeups])</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="tb-card-title">{{ __('Upcoming classes') }} <span class="text-xs text-secondary fw-normal">· {{ __('next 7 days') }}</span></h6>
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
      <h6 class="tb-card-title">{{ __('My leave') }}</h6>
      <a href="{{ route('my_leave.index') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Apply leave') }}</a>
    </div>
    @include('my_leave._balances')
  </div>
</div>
@endsection
