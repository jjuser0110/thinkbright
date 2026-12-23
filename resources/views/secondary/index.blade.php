@extends('layouts.app')

@section('title', __('Secondary Classes'))

@section('body')
<x-page-header :title="__('Secondary Classes')" :subtitle="__('Group classes for secondary school: 2 hours a week. Form 1 – 3 up to 8 students, Form 4 – 6 up to 6.')">
  <a href="{{ route('secondary.timetable') }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-calendar-week me-1"></i>{{ __('Timetable') }}</a>
  <a href="{{ route('secondary.create') }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add class') }}</a>
</x-page-header>
<div class="tb-stats mb-4">
  <x-stat-card icon="fa-people-group" :label="__('Classes')" :value="$classes->count()" />
  <x-stat-card icon="students" :label="__('Students')" :value="$classes->sum('taken')" />
  <x-stat-card icon="fa-chair" :label="__('Seats left')" :value="$classes->sum(fn ($c) => max(0, $c->capacity - $c->taken))" />
  <x-stat-card icon="fees" :label="__('Fees / month')" :value="'RM '.number_format($classes->sum(fn ($c) => $c->monthly_fee * $c->taken), 2)" />
</div>
@include('secondary._load', ['route' => 'secondary.index'])
<x-filter-row table="#sec-table" :placeholder="__('Search subject or teacher...')">
  <form method="GET">
    <select name="level" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="{{ __('Form') }}">
      <option value="">{{ __('All forms') }}</option>
      @foreach (\App\Models\SecondaryClass::LEVELS as $key => [$name])
        <option value="{{ $key }}" @selected($level === $key)>{{ $name }}</option>
      @endforeach
    </select>
    <select name="teacher_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="{{ __('Teacher') }}">
      <option value="">{{ __('All teachers') }}</option>
      @foreach ($teachers as $t)
        <option value="{{ $t->id }}" @selected($teacherId == $t->id)>{{ $t->name }}</option>
      @endforeach
    </select>
    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
      <option value="active" @selected($status === 'active')>{{ __('Running now') }}</option>
      <option value="ended" @selected($status === 'ended')>{{ __('Ended / inactive') }}</option>
      <option value="all" @selected($status === 'all')>{{ __('All') }}</option>
    </select>
  </form>
</x-filter-row>

<div class="card">
  <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Secondary Classes') }}</h2></div>
  <div class="card-body">
    <table id="sec-table" class="table table-striped align-middle tb-list mb-0">
      <thead>
        <tr>
          <th>{{ __('Subject') }}</th>
          <th>{{ __('Form') }}</th>
          <th>{{ __('Teacher') }}</th>
          <th>{{ __('Weekly slot') }}</th>
          <th class="text-center">{{ __('Students') }}</th>
          <th class="text-end">{{ __('Fee / month') }}</th>
          <th class="no-sort text-end">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($classes as $c)
          <tr>
            <td><a href="{{ route('secondary.show', $c) }}" class="tb-cell-title">{{ $c->subject }}</a>@unless ($c->is_active)<x-status value="inactive" :label="__('Inactive')" class="ms-1" />@endunless</td>
            <td><span class="tb-status tb-status-neutral">{{ $c->levelName() }}</span></td>
            <td>{{ $c->teacher?->name }}</td>
            <td data-order="{{ $c->day }}{{ $c->start_time }}"><span class="tb-slot-chip"><i class="fa-regular fa-calendar"></i>{{ $c->dayName() }} {{ $c->timeRange() }}</span></td>
            <td class="text-center" data-order="{{ $c->taken }}">
              {{ $c->taken }}/{{ $c->capacity }}
              @if ($c->taken >= $c->capacity)<x-status tone="danger" :label="__('Full')" class="ms-1" />@endif
            </td>
            <td class="text-end">{{ number_format($c->monthly_fee, 2) }}</td>
            <td class="text-end">
              <x-actions>
                <a href="{{ route('secondary.show', $c) }}" title="{{ __('Students') }}" aria-label="{{ __('Students') }}"><i class="fa-solid fa-users"></i></a>
                <a href="{{ route('secondary.edit', $c) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
              </x-actions>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#sec-table', 'options' => ['order' => [[3, 'asc']], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']], 'language' => ['emptyTable' => __('No secondary classes yet.')]]])
@endsection
