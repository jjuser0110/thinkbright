@extends('layouts.app')

@section('title', __('My 1-to-1 Classes'))

@section('body')
<x-page-header :subtitle="__('Your weekly 1-to-1 lessons and students.')" :title="__('My 1-to-1 Classes')" />
<div class="mb-4">@include('attendance._recent', ['recent' => $recent, 'recentMakeups' => $recentMakeups])</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header pb-0">
        <h6 class="tb-card-title">{{ __('Upcoming classes (next 14 days)') }}</h6>
      </div>
      <div class="card-body">
        @include('makeup._teacher_list')
        @include('my_classes._upcoming', ['sessions' => $sessions])
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-start">
        <h6 class="tb-card-title">{{ __('My weekly classes') }}</h6>
        <div class="text-end">
          <p class="text-xs text-secondary mb-0">{{ __('Commission this month') }}</p>
          <h6 class="mb-0">RM {{ number_format($commission, 2) }}</h6>
          <p class="text-xs text-secondary mb-0">{{ __(':count lesson(s) taught', ['count' => $commissionDetail['lessons']->count()]) }}@if ($commissionDetail['handling'] > 0) · {{ __('handling') }} RM {{ number_format($commissionDetail['handling'], 2) }}@endif</p>
          @if ($commissionDetail['missed']->isNotEmpty())
            <p class="text-xs text-danger mb-0" title="{{ $commissionDetail['missed']->map(fn ($l) => $l['date'].' '.$l['class']->student?->name)->implode(', ') }}">{{ __(':count lesson(s) not completed: RM:amount not earned', ['count' => $commissionDetail['missed']->count(), 'amount' => number_format($commissionDetail['missed']->sum('commission'), 2)]) }}</p>
          @endif
        </div>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead>
              <tr>
                <th>{{ __('Day & time') }}</th>
                <th>{{ __('Student') }}</th>
                <th>{{ __('Subject') }}</th>
                <th class="text-end">{{ __('Commission') }}</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($classes as $c)
                <tr>
                  <td class="text-sm text-nowrap">{{ $c->dayName() }}<br><span class="text-secondary">{{ $c->timeRange() }}</span></td>
                  <td class="text-sm">{{ $c->student?->displayName() }}<br><span class="text-xs text-secondary">{{ $c->student?->school?->name }}</span>@if ($c->student && \App\Models\StudentResult::ready())<br><a href="{{ route('student_result.show', $c->student) }}" class="text-xs">{{ __('Student results') }}</a>@endif</td>
                  <td class="text-sm">{{ $c->subject }}</td>
                  <td class="text-sm text-end">RM {{ number_format($c->commissionAmount(), 2) }}</td>
                </tr>
              @empty
                <tr><td colspan="4"><x-empty :message="__('You have no 1-to-1 classes yet.')" icon="one_to_one" /></td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

@if ($handled->isNotEmpty())
  <div class="card mt-4">
    @include('user._handling', ['title' => __('Teachers I handle'), 'url' => route('my_classes.index')])
  </div>
@endif
@endsection
