@extends('layouts.app')

@section('title', isset($school) ? __('Edit School') : __('Add School'))

@section('body')
<x-page-header :title="isset($school) ? __('Edit School') : __('Add School')" :subtitle="__('Schools the students go to, and each school\'s transport fee.')" />
<form method="POST" action="{{ isset($school) ? route('school.update', $school) : route('school.store') }}">
  @csrf
  <x-form-layout :title="__('School')" icon="schools" :back="route('school.index')"
    :summary="[__('School Name') => 'name', __('Transport fee (RM / month)') => 'transport_fee', __('Pickup time') => 'pm_pickup_time']">
    <div class="row g-3">
      <div class="col-md-8">
        <label class="form-label tb-required" for="name">{{ __('School Name') }}</label>
        <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $school->name ?? '') }}" required autocomplete="off">
      </div>
      <div class="col-md-4">
        <label class="form-label" for="transport_fee">{{ __('Transport fee (RM / month)') }}</label>
        <input type="number" step="0.01" min="0" class="form-control" id="transport_fee" name="transport_fee" value="{{ old('transport_fee', $school->transport_fee ?? '') }}" placeholder="{{ __('e.g. 80') }}">
        <div class="form-text">{{ __('Charged to students from this school who take transport.') }}</div>
      </div>
      <div class="col-md-8">
        <label class="form-label" for="address">{{ __('Address / area') }}</label>
        <textarea class="form-control" id="address" name="address" rows="2">{{ old('address', $school->address ?? '') }}</textarea>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="pm_pickup_time">{{ __('Pickup time') }}</label>
        <input type="time" class="form-control" id="pm_pickup_time" name="pm_pickup_time" value="{{ old('pm_pickup_time', isset($school) && ($school->pm_pickup_time ?: $school->am_pickup_time) ? substr($school->pm_pickup_time ?: $school->am_pickup_time, 0, 5) : '') }}">
        <div class="form-text">{{ __('When school ends. Used by transport assignments without their own time.') }}</div>
      </div>
    </div>
  </x-form-layout>
</form>
@endsection
