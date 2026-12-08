@extends('layouts.app')

@section('title', __('1-to-1 Timetable'))

@php
  $admin = auth()->user()->isAdmin();
  $today = now()->dayOfWeekIso;
  $teacherName = $teacherId ? ($teachers->firstWhere('id', $teacherId)?->name ?? auth()->user()->name) : null;
@endphp

@section('body')
<div class="row g-3 mb-3">
  @foreach ([
    [__('1 week'), __(':n lesson(s)', ['n' => $count]), 'fa-calendar-week', ''],
    [$monthName, __(':n lesson(s)', ['n' => $thisMonth]), 'fa-calendar-days', 'text-primary'],
  ] as [$label, $value, $icon, $color])
    <div class="col-6 col-md-3">
      <div class="card h-100"><div class="card-body p-3">
        <p class="text-xs mb-1 text-secondary text-uppercase font-weight-bold"><i class="fa-solid {{ $icon }} me-1"></i>{{ $label }}</p>
        <h5 class="mb-0 {{ $color }}">{{ $value }}</h5>
      </div></div>
    </div>
  @endforeach
</div>

<div class="card">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div>
      <h6 class="mb-0">{{ __('1-to-1 weekly timetable') }}@if ($teacherName) · {{ $teacherName }}@endif</h6>
      <p class="text-sm text-secondary mb-0">{{ __(':count class(es) running or starting soon.', ['count' => $count]) }}</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center no-print">
      @if ($admin)
        <form method="GET">
          <select name="teacher_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="{{ __('Teacher') }}">
            <option value="">{{ __('All teachers') }}</option>
            @foreach ($teachers as $t)
              <option value="{{ $t->id }}" @selected($teacherId == $t->id)>{{ $t->name }}</option>
            @endforeach
          </select>
        </form>
      @endif
      <button type="button" class="btn btn-sm btn-outline-secondary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-bordered tb-timetable mb-0">
        <thead>
          <tr>
            @foreach ($week as $day => $slots)
              <th class="text-center {{ $day === $today ? 'tb-today' : '' }}">{{ __(\App\Models\OneToOneClass::DAYS[$day]) }}</th>
            @endforeach
          </tr>
        </thead>
        <tbody>
          <tr>
            @foreach ($week as $day => $slots)
              <td class="{{ $day === $today ? 'tb-today' : '' }}">
                @forelse ($slots as $class)
                  <div class="tb-slot">
                    <span class="tb-slot-time">{{ $class->timeRange() }}</span>
                    <span>{{ $class->subject }}</span>
                    <span class="d-block text-xs"><i class="fa-solid fa-child me-1"></i>{{ $class->student?->name }}</span>
                    @if (! $teacherId && $class->teacher)
                      <span class="d-block text-xs text-secondary"><i class="fa-solid fa-user me-1"></i>{{ $class->teacher->name }}</span>
                    @endif
                    @if ($class->start_date && $class->start_date->isFuture())
                      <span class="d-block text-xs text-warning">{{ __('Starts :date', ['date' => $class->start_date->format('d M')]) }}</span>
                    @endif
                  </div>
                @empty
                  <span class="text-xs text-secondary">{{ __('No classes') }}</span>
                @endforelse
              </td>
            @endforeach
          </tr>
        </tbody>
      </table>
    </div>
    @if ($admin)
      <p class="text-xs text-secondary mt-2 mb-0 no-print">{{ __('Add or change classes in') }} <a href="{{ route('one_to_one.index') }}">{{ __('1-to-1 Classes') }}</a>. <a href="{{ route('timetable_publish.index') }}">{{ __('Next week & publish') }}</a></p>
    @endif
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
