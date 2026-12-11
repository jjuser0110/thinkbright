@extends('layouts.app')

@section('title', __('1-to-1 Timetable'))

@php
  $admin = auth()->user()->isAdmin();
  $today = now()->dayOfWeekIso;
  $teacherName = $teacherId ? ($teachers->firstWhere('id', $teacherId)?->name ?? auth()->user()->name) : null;
@endphp

@section('body')
<x-page-header :title="__('1-to-1 Timetable')" :subtitle="$weekStart->format('d M').' – '.$weekStart->copy()->addDays(6)->format('d M Y')" />
<div class="row g-3 mb-3">
  @foreach ([
    [__('This week'), __(':n lesson(s)', ['n' => $weekLessons]), 'fa-calendar-week', ''],
    [$monthName, __(':n lesson(s)', ['n' => $thisMonth]), 'fa-calendar-days', 'text-primary'],
  ] + ($admin && $clashCount ? [[__('Time clash'), __(':n lesson(s)', ['n' => $clashCount]), 'fa-triangle-exclamation', 'text-warning']] : []) as [$label, $value, $icon, $color])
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
      <h6 class="tb-card-title">{{ __('1-to-1 weekly timetable') }}@if ($teacherName) · {{ $teacherName }}@endif</h6>
      <p class="text-sm text-secondary mb-0">{{ $weekStart->format('d M') }} – {{ $weekStart->copy()->addDays(6)->format('d M Y') }} · {{ __('always up to date') }}</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center no-print">
      @include('one_to_one._week_nav')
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
              @php $date = $weekStart->copy()->addDays($day - 1); @endphp
              <th class="text-center {{ $date->isToday() ? 'tb-today' : '' }}">{{ __(\App\Models\OneToOneClass::DAYS[$day]) }}<span class="d-block text-xs font-weight-normal">{{ $date->format('d M') }}</span></th>
            @endforeach
          </tr>
        </thead>
        <tbody>
          <tr>
            @foreach ($week as $day => $slots)
              <td class="{{ $weekStart->copy()->addDays($day - 1)->isToday() ? 'tb-today' : '' }}">
                @forelse ($slots as $r)
                  <div class="tb-slot {{ $r['kind'] === 'leave' ? 'opacity-6' : '' }}" @if ($admin && $r['clash']) style="box-shadow:0 0 0 2px #f53939" @endif>
                    <span class="tb-slot-time">{{ $r['start'] }}–{{ $r['end'] }}</span>
                    <span>{{ $r['subject'] }}</span>
                    <span class="d-block text-xs"><i class="fa-solid fa-child me-1"></i>{{ $r['student'] }}</span>
                    @if (! $teacherId && $r['teacher'])
                      <span class="d-block text-xs text-secondary"><i class="fa-solid fa-user me-1"></i>{{ $r['teacher'] }}</span>
                    @endif
                    @if ($r['kind'] === 'cover')<span class="badge bg-gradient-info">{{ __('Cover teacher') }}</span>
                    @elseif ($r['kind'] === 'makeup')<span class="badge bg-gradient-primary">{{ __('Make-up') }}</span>
                    @elseif ($r['kind'] === 'leave')<span class="badge bg-gradient-secondary">{{ __('On leave') }}</span>@endif
                    @if ($admin && $r['clash'])<span class="badge bg-gradient-danger">{{ __('Time clash') }}</span>@endif
                    @if ($admin)
                      <span class="d-block no-print mt-1">
                        <a href="{{ route('one_to_one.edit', ['one_to_one' => $r['class_id'], 'back' => request()->fullUrl()]) }}" class="text-xs"><i class="fa-solid fa-pen me-1"></i>{{ $r['clash'] ? __('Change time / teacher') : __('Edit') }}</a>
                        @if (in_array($r['kind'], ['makeup', 'cover', 'leave'], true))<a href="{{ route('makeup.index') }}" class="text-xs ms-2">{{ __('Make-ups') }}</a>@endif
                      </span>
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
      <p class="text-xs text-secondary mt-2 mb-0 no-print">{{ __('Add or change classes in') }} <a href="{{ route('one_to_one.index') }}">{{ __('1-to-1 Classes') }}</a>.</p>
    @endif
  </div>
</div>
@endsection
