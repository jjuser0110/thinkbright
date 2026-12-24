@extends('layouts.app')

@section('title', __('Secondary Timetable'))

@php
  $admin = auth()->user()->isAdmin();
  $teacherName = $teacherId ? ($teachers->firstWhere('id', $teacherId)?->name ?? auth()->user()->name) : null;
@endphp

@section('body')
<x-page-header :title="__('Secondary Timetable').($teacherName ? ' · '.$teacherName : '')" :subtitle="$weekStart->format('d M').' – '.$weekStart->copy()->addDays(6)->format('d M Y')">
  <div class="d-flex flex-wrap gap-2 align-items-center no-print">
    @include('one_to_one._week_nav')
    @if ($admin)
      <form method="GET">
        <select name="teacher_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="{{ __('Teacher') }}">
          <option value="">{{ __('All teachers') }}</option>
          @foreach ($teachers as $t)<option value="{{ $t->id }}" @selected($teacherId == $t->id)>{{ $t->name }}</option>@endforeach
        </select>
      </form>
    @endif
    <button type="button" class="btn btn-sm btn-outline-secondary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
  </div>
</x-page-header>
{{-- Same four cards as the 1-to-1 timetable: this week, this month, students, then Full classes. --}}
<div class="tb-stats tb-stats-4 mb-4">
  <x-stat-card icon="fa-calendar-week" :label="__('This week')" :value="__(':n lesson(s)', ['n' => $weekLessons])" />
  <x-stat-card icon="fa-calendar-days" :label="$monthName" :value="__(':n lesson(s)', ['n' => $thisMonth])" />
  <x-stat-card icon="students" :label="__('Students')" :value="$students" />
  <x-stat-card icon="fa-chair" :label="__('Full classes')" :value="$full" :class="$full ? 'tb-stat-warn' : ''" />
</div>

@if ($admin)@include('secondary._load', ['route' => 'secondary.timetable'])@endif
<div class="table-responsive">
  <table class="table table-bordered tb-timetable mb-0">
    <thead>
      <tr>
        @foreach ($week as $day => $slots)
          @php $date = $weekStart->copy()->addDays($day - 1); @endphp
          <th class="text-center {{ $date->isToday() ? 'tb-today' : '' }}">{{ __(\App\Models\OneToOneClass::DAYS[$day]) }}<span class="d-block text-xs font-weight-normal">{{ $date->format('d M') }}</span><span class="tb-day-count">{{ __(':n class(es)', ['n' => $slots->where('off', false)->count()]) }}</span></th>
        @endforeach
      </tr>
    </thead>
    <tbody>
      <tr>
        @foreach ($week as $day => $slots)
          <td class="{{ $weekStart->copy()->addDays($day - 1)->isToday() ? 'tb-today' : '' }}">
            @forelse ($slots as $s)
              @php $c = $s['class']; @endphp
              <div class="tb-slot {{ $s['off'] ? 'opacity-6' : '' }}">
                <span class="tb-slot-time">{{ $s['time'] }}</span>
                <span>{{ $c->subject }}</span>
                <span class="d-block text-xs">{{ $c->levelName() }} · <i class="fa-solid fa-users me-1"></i>{{ $s['seats'] }}/{{ $c->capacity }}</span>
                @if ($s['label'])<span class="badge bg-gradient-{{ $s['tone'] }} text-wrap">{{ $s['label'] }}</span>@endif
                @if ($s['seats'] >= $c->capacity)<span class="badge bg-gradient-danger">{{ __('Full') }}</span>@endif
                @if (! $teacherId && $s['teacher'])<span class="d-block text-xs text-secondary"><i class="fa-solid fa-user me-1"></i>{{ $s['teacher'] }}</span>@endif
                @if ($admin)<span class="d-block no-print mt-1"><a href="{{ route('secondary.show', $c) }}" class="text-xs"><i class="fa-solid fa-users me-1"></i>{{ __('Students') }}</a>@if ($s['label'])<a href="{{ route('makeup.index', ['type' => 'secondary', 'status' => 'all']) }}" class="text-xs ms-2">{{ __('Make-ups') }}</a>@endif</span>@endif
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
  <p class="text-xs text-secondary mt-2 mb-0 no-print">{{ __('Add or change classes in') }} <a href="{{ route('secondary.index') }}">{{ __('Secondary Classes') }}</a>.</p>
@endif
@endsection
