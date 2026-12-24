@extends('layouts.app')

@section('title', __('Transport'))

@section('body')
<x-page-header :title="__('Transport')" :subtitle="__('Assignments & drivers')">
  <a href="{{ route('transport.create') }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add assignment') }}</a>
</x-page-header>
{{-- Simple counts of the lists below. --}}
<div class="tb-stats mb-4">
  <x-stat-card icon="transport" :label="__('Assignments')" :value="$assignments->count()" />
  <x-stat-card icon="students" :label="__('Students')" :value="$assignments->pluck('student_id')->filter()->unique()->count()" />
  <x-stat-card icon="fa-id-card" :label="__('Active drivers')" :value="$drivers->where('is_active', true)->count()" :sub="__(':n in total', ['n' => $drivers->count()])" />
</div>
<x-filter-row table="#transport-table" :placeholder="__('Search driver, school or student...')" />
<div class="card">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Assignments') }}</h2>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="transport-table" class="table table-striped align-middle tb-list mb-0">
        <thead><tr><th>{{ __('Driver / teacher') }}</th><th>{{ __('Pickup time') }}</th><th>{{ __('School') }}</th><th>{{ __('Student') }}</th><th>{{ __('Days') }}</th><th>{{ __('Week') }}</th><th class="no-sort text-end">{{ __('Action') }}</th></tr></thead>
        <tbody>
          @foreach ($assignments as $a)
            <tr>
              <td><span class="tb-cell-title d-inline">{{ $a->personName() ?? '—' }}</span>@if ($a->teacher_id) <span class="tb-status tb-status-info ms-1">{{ __('Teacher') }}</span>@endif
                @if (($a->driver && ! $a->driver->is_active) || (! $a->driver && $a->teacher && ! $a->teacher->worksOn(today()))) <x-status tone="warning" :label="__('Inactive')" />@endif</td>
              <td class="text-sm text-nowrap">{{ $a->time() ?? '—' }}@unless ($a->pickup_time) <span class="text-xs text-secondary">({{ __('school time') }})</span>@endunless</td>
              <td class="text-sm">{{ $a->school?->name ?? '—' }}</td>
              <td class="text-sm">{{ $a->student?->name }}</td>
              <td class="text-sm">{{ $a->daysLabel() }}</td>
              <td class="text-sm">{{ $a->week_start ? $a->week_start->format('d M Y') : __('Every week') }}</td>
              <td class="text-end">
                <x-actions>
                  <a href="{{ route('transport.edit', $a) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
                  <form method="POST" action="{{ route('transport.destroy', $a) }}" class="d-inline" onsubmit="return confirm('{{ __('Delete this assignment?') }}')">
                    @csrf @method('DELETE')
                    <button class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fa-solid fa-trash-alt"></i></button>
                  </form>
                </x-actions>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Drivers') }} <span class="text-xs text-secondary fw-normal">({{ __('no login') }})</span></h2></div>
  <div class="card-body">
    @foreach ($drivers as $d)
      {{-- All branches: a small heading each time the branch changes (drivers are sorted by branch). --}}
      @allbranches
        @if ($loop->first || $drivers[$loop->index - 1]->branch_id !== $d->branch_id)
          <div class="tb-overline {{ $loop->first ? '' : 'mt-3' }} mb-1">{{ $d->branch?->name ?? '—' }}</div>
        @endif
      @endallbranches
      <form method="POST" action="{{ route('transport.driver.update', $d) }}" class="row g-2 align-items-center mb-2">
        @csrf @method('PUT')
        <div class="col-md-3"><input class="form-control form-control-sm" name="name" value="{{ $d->name }}" required></div>
        <div class="col-md-2"><input class="form-control form-control-sm" name="phone" value="{{ $d->phone }}" placeholder="{{ __('Phone') }}"></div>
        <div class="col-md-2"><input class="form-control form-control-sm" name="vehicle" value="{{ $d->vehicle }}" placeholder="{{ __('Vehicle') }}"></div>
        <div class="col-md-3"><input class="form-control form-control-sm" name="note" value="{{ $d->note }}" placeholder="{{ __('Note') }}"></div>
        <div class="col-6 col-md-1">
          <input type="hidden" name="is_active" value="0">
          <div class="form-check form-switch mb-0 d-flex align-items-center gap-2 ps-0">
            <input class="form-check-input ms-0 mt-0" type="checkbox" role="switch" id="driver-active-{{ $d->id }}" name="is_active" value="1" @checked($d->is_active)>
            <label class="form-check-label text-xs mb-0" for="driver-active-{{ $d->id }}">{{ __('Active') }}</label>
          </div>
        </div>
        <div class="col-6 col-md-1 text-end">
          <x-actions>
            <button type="submit" title="{{ __('Save') }}" aria-label="{{ __('Save') }}"><i class="fa-solid fa-floppy-disk"></i></button>
            <button type="submit" form="delete-driver-{{ $d->id }}" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="fa-solid fa-trash-alt"></i></button>
          </x-actions>
        </div>
      </form>
      <form method="POST" action="{{ route('transport.driver.destroy', $d) }}" id="delete-driver-{{ $d->id }}" class="d-none" onsubmit="return confirm(@js(__('Delete this driver?')))">@csrf @method('DELETE')</form>
    @endforeach
    <form method="POST" action="{{ route('transport.driver.store') }}" class="row g-2 align-items-center mt-3">
      @csrf
      <div class="col-md-3"><input class="form-control form-control-sm" name="name" placeholder="{{ __('New driver name') }}" required></div>
      <div class="col-md-2"><input class="form-control form-control-sm" name="phone" placeholder="{{ __('Phone') }}"></div>
      <div class="col-md-2"><input class="form-control form-control-sm" name="vehicle" placeholder="{{ __('Vehicle') }}"></div>
      <div class="col-md-3"><input class="form-control form-control-sm" name="note" placeholder="{{ __('Note') }}"></div>
      <div class="col-md-2 text-end"><button class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add driver') }}</button></div>
    </form>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#transport-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('No transport assignments yet.')]]])
@endsection
