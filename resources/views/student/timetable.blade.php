@extends('layouts.app')

@section('title', __('Timetable').' · '.$student->name)

@section('body')
<div class="card">
  <div class="card-header pb-0 d-flex justify-content-between align-items-start">
    <div>
      <h5 class="mb-0">{{ $student->name }}@if ($student->c_name) <span class="text-secondary">{{ $student->c_name }}</span>@endif</h5>
      <p class="text-sm text-secondary mb-0">{{ __('Weekly timetable') }} · {{ now()->format('d M Y') }}</p>
    </div>
    <div class="d-flex gap-2 no-print">
      <a href="{{ $back }}" class="btn btn-sm btn-outline-secondary mb-0">{{ __('Back') }}</a>
      <button type="button" class="btn btn-sm bg-gradient-primary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
    </div>
  </div>
  <div class="card-body">
    @include('student._timetable')
    <p class="text-xs text-secondary mt-2 mb-0">
      <span class="tb-slot tb-slot-class d-inline-block py-0 px-2 mb-0">{{ __('1-to-1 class') }}</span>
      <span class="tb-slot tb-slot-daycare d-inline-block py-0 px-2 mb-0">{{ __('Daycare') }}</span>
      <span class="tb-slot tb-slot-makeup d-inline-block py-0 px-2 mb-0">{{ __('Make-up / cover (next 7 days)') }}</span>
    </p>
  </div>
</div>
@if (isset($nextMonday))
<div class="card mt-4">
  <div class="card-header pb-0"><h6 class="mb-0">{{ __('Next week') }} <span class="text-sm text-secondary font-weight-normal">· {{ $nextMonday->format('d M') }} – {{ $nextMonday->copy()->addDays(6)->format('d M') }}</span></h6></div>
  <div class="card-body">
    @if ($nextWeek === null)
      <p class="text-sm text-secondary mb-0">{{ __('The timetable for next week is not published yet.') }}</p>
    @else
      @include('timetable_publish._rows', ['rows' => $nextWeek, 'showTeacher' => $showTeacher ?? true])
    @endif
  </div>
</div>
@endif
@endsection
