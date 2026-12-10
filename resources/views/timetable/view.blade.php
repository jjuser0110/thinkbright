@extends('layouts.app')

@section('title', __('Daycare Timetable'))

@section('body')
<x-page-header :title="__('Daycare Timetable')" :subtitle="__('Weekly timetable (Monday – Friday)')">
  <button type="button" class="btn btn-sm btn-outline-secondary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
</x-page-header>
<div class="card">
  <div class="card-body">
    @include('timetable._grid')
  </div>
</div>
@endsection
