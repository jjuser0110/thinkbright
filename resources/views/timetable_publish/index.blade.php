@extends('layouts.app')

@section('title', __('Weekly timetable'))

@section('body')
<div class="card mb-4">
  <div class="card-body py-3 d-flex flex-wrap gap-2 align-items-center justify-content-between">
    <div>
      <a class="btn btn-sm btn-outline-secondary mb-0" href="{{ route('timetable_publish.index', ['week' => $monday->copy()->subWeek()->toDateString()]) }}">&laquo; {{ __('Previous week') }}</a>
      <strong class="mx-2">{{ $monday->format('d M') }} – {{ $monday->copy()->addDays(6)->format('d M Y') }}</strong>
      <a class="btn btn-sm btn-outline-secondary mb-0" href="{{ route('timetable_publish.index', ['week' => $monday->copy()->addWeek()->toDateString()]) }}">{{ __('Next week') }} &raquo;</a>
    </div>
    <form method="POST" action="{{ route('timetable_publish.publish') }}" class="mb-0">
      @csrf
      <input type="hidden" name="week" value="{{ $monday->toDateString() }}">
      <button class="btn btn-primary btn-sm mb-0">{{ __('Publish this week') }}</button>
    </form>
  </div>
</div>

@foreach ($weeks as $w)
  <div class="card mb-4">
    <div class="card-header pb-0 d-flex justify-content-between align-items-center">
      <h6 class="mb-0">{{ $w['branch']?->name }}</h6>
      <span class="text-sm">
        @if (! $w['publication'])
          <span class="badge bg-gradient-warning">{{ __('Draft') }}</span> <span class="text-xs text-secondary">{{ __('Only admins see it') }}</span>
        @else
          <span class="badge bg-gradient-success">{{ $w['publication']->statusLabel() }}</span>
          <span class="text-xs text-secondary">{{ $w['publication']->published_at?->format('d/m/Y H:i') }} · {{ $w['publication']->publisher?->name }}</span>
          @if ($w['changed'])<span class="badge bg-gradient-danger ms-1">{{ __('Changed since published: publish again') }}</span>@endif
        @endif
      </span>
    </div>
    <div class="card-body">
      @include('timetable_publish._rows', ['rows' => $w['rows'], 'showClashes' => true])
    </div>
  </div>
@endforeach
<p class="text-xs text-secondary">{{ __('Change classes in') }} <a href="{{ route('one_to_one.index') }}">{{ __('1-to-1 Classes') }}</a> {{ __('or') }} <a href="{{ route('makeup.index') }}">{{ __('Make-up') }}</a>, {{ __('then publish again.') }}</p>
@endsection
