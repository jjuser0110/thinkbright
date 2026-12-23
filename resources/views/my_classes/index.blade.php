@extends('layouts.app')

@section('title', __('My classes'))

@section('body')
{{-- All the classes I teach (1-to-1 and secondary), their students and commission. What is on today and attendance are on Today / Attendance. --}}
<x-page-header :subtitle="__('All the classes you teach: students, day and time, and your commission.')" :title="__('My classes')">
  <a href="{{ route('attendance.index') }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-clipboard-check me-1"></i>{{ __('Attendance') }}</a>
  <a href="{{ route('one_to_one_timetable') }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-calendar-week me-1"></i>{{ __('Timetable') }}</a>
</x-page-header>

@php
  // Commission lines of this month, split: 1-to-1 card and secondary card.
  $isSec = fn ($l) => $l['class'] instanceof \App\Models\SecondaryClass;
  $lessons = $commissionDetail['lessons'];
  $missed = $commissionDetail['missed'];
  $lessonsPerMonth = \App\Models\Setting::oneToOneLessons();
@endphp

@include('my_classes._card', [
  'id' => 'one-to-one', 'title' => __('My 1-to-1 classes'), 'icon' => 'one_to_one', 'empty' => __('You have no 1-to-1 classes yet.'),
  'lessons' => $lessons->reject($isSec), 'missed' => $missed->reject($isSec),
  'rows' => $classes->map(fn ($c) => ['day' => $c->dayName(), 'time' => $c->timeRange(), 'subject' => $c->subject, 'sub' => __('1-to-1'),
      'students' => collect([$c->student])->filter(), 'commission' => $c->commissionAmount() / $lessonsPerMonth, 'per' => __('per lesson')]),
])

@if ($secondary->isNotEmpty() || $lessons->filter($isSec)->isNotEmpty())
  @include('my_classes._card', [
    'id' => 'secondary', 'title' => __('My secondary classes'), 'icon' => 'secondary', 'empty' => '',
    'lessons' => $lessons->filter($isSec), 'missed' => $missed->filter($isSec),
    'rows' => $secondary->map(fn ($c) => ['day' => $c->dayName(), 'time' => $c->timeRange(), 'subject' => $c->subject,
        'sub' => $c->levelName().' · '.$c->students->count().'/'.$c->capacity, 'students' => $c->students,
        'commission' => $c->commissionPerStudent(), 'per' => __('per student per lesson')]),
  ])
@endif

@if ($handled->isNotEmpty())
  <div class="card mt-4">
    @include('user._handling', ['title' => __('Teachers I handle'), 'url' => route('my_classes.index')])
  </div>
@endif
@endsection
