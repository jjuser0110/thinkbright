@extends('layouts.app')

@section('title', __('Timetable').' · '.$student->name)

@section('body')
<x-page-header :title="$student->name.($student->c_name ? ' '.$student->c_name : '')" :subtitle="__('Weekly timetable').' · '.$weekStart->format('d M').' – '.$weekStart->copy()->addDays(6)->format('d M Y')" :back="$back">
  <div class="d-flex flex-wrap gap-2 no-print">
    @include('one_to_one._week_nav')
    <button type="button" class="btn btn-sm bg-gradient-primary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
  </div>
</x-page-header>
<div class="card">
  <div class="card-body">
    @include('student._timetable')
    <p class="text-xs text-secondary mt-2 mb-0">
      <span class="tb-slot tb-slot-class d-inline-block py-0 px-2 mb-0">{{ __('1-to-1 class') }}</span>
      <span class="tb-slot tb-slot-daycare d-inline-block py-0 px-2 mb-0">{{ __('Daycare') }}</span>
      <span class="tb-slot tb-slot-makeup d-inline-block py-0 px-2 mb-0">{{ __('Make-up / cover') }}</span>
    </p>
  </div>
</div>
@endsection
