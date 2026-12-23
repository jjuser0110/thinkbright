@extends('layouts.app')

@section('title', __('Students'))

@php
  // One small coloured chip per service; the chip is the on / off switch.
  $serviceNames = ['daycare' => __('Daycare')] + \App\Models\Student::foodServices() + ['transport' => __('Transport')];
  $services = collect($serviceNames)->map(fn ($name, $key) => [\App\Support\Ui::icon($key), $name])->all();
  $serviceNames += ['one_to_one' => __('1-to-1')] + (\App\Models\SecondaryClass::ready() ? ['secondary' => __('Secondary')] : []);
@endphp

@section('body')
<x-page-header :title="__('Students')" :subtitle="__('Manage students, their schools, parents and the services they use.')">
  <a href="{{ route('student.create') }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Student') }}</a>
</x-page-header>

{{-- Count cards: active students per service. Clicking one shows only those students; clicking it again shows everyone. --}}
<div class="tb-stats tb-stats-4 mb-4">
  <x-stat-card icon="students" :label="__('Active students')" :value="$totals['students']" :sub="__(':n inactive', ['n' => $totals['inactive']])" :href="route('student.index')" :active="! $service" />
  @foreach ([
    ['daycare', __('Daycare students')],
    ['bath', __('Bath')],
    ['lunch', __('Lunch')],
    ['tea_break', __('Tea break')],
    ['transport', __('Transport students')],
    ['one_to_one', __('1-to-1 students')],
    ...(\App\Models\SecondaryClass::ready() ? [['secondary', __('Secondary students')]] : []),
  ] as [$key, $label])
    <x-stat-card :icon="$key" :label="$label" :value="$totals[$key]" :href="$service !== $key ? route('student.index', ['service' => $key]) : route('student.index')" :active="$service === $key" :sub="$service === $key ? __('Showing only these') : __('Tap to show only these')" />
  @endforeach
  <x-stat-card icon="money" :label="__('Monthly total')" :value="'RM '.number_format($totals['amount'], 2)" :sub="__('Active students, before days off')" />
</div>

<x-filter-row table="#student-table" :placeholder="__('Search by name, parent, school...')">
  <form method="GET" action="{{ route('student.index') }}" class="d-flex gap-2">
    <select name="service" class="form-select" onchange="this.form.submit()" aria-label="{{ __('Services') }}">
      <option value="">{{ __('All services') }}</option>
      @foreach ($serviceNames as $key => $name)
        <option value="{{ $key }}" @selected($service === $key)>{{ $name }}</option>
      @endforeach
    </select>
    <select name="level" class="form-select" onchange="this.form.submit()" aria-label="{{ __('Level') }}">
      <option value="">{{ __('All levels') }}</option>
      <option value="primary" @selected($level === 'primary')>{{ __('Primary (Year 1 – 6)') }}</option>
      <option value="secondary" @selected($level === 'secondary')>{{ __('Secondary (Form 1 – 6)') }}</option>
      @foreach (\App\Models\Student::LEVELS as $n => $name)<option value="{{ $n }}" @selected((string) $level === (string) $n)>{{ __($name) }}</option>@endforeach
    </select>
  </form>
</x-filter-row>

<div class="card">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Students') }}
      @if ($service)
        <span class="tb-status tb-status-info ms-2">{{ $serviceNames[$service] }}</span>
        <a href="{{ route('student.index') }}" class="tb-link-sm ms-1">{{ __('Show all') }}</a>
      @endif
    </h2>
  </div>
  <div class="card-body">
    <div class="table-responsive">
    <table id="student-table" class="table table-striped align-middle tb-list mb-0">
      <thead>
        <tr>
          <th>{{ __('Name') }}</th>
          @allbranches<th>{{ __('Branch') }}</th>@endallbranches
          <th>{{ __('School & level') }}</th>
          <th>{{ __('Class') }}</th>
          <th>{{ __('Parent & contact') }}</th>
          <th title="{{ __('Click to switch on / off') }}">{{ __('Services') }}</th>
          <th class="text-end">{{ __('Total / month') }}</th>
          <th>{{ __('Status') }}</th>
          <th class="no-sort text-end">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($student as $s)
          <tr>
            <td data-order="{{ $s->name }}">
              <a href="{{ route('student.show', $s) }}" class="tb-cell-title">{{ $s->name }}</a>
              @if ($s->c_name)<span class="tb-cell-sub">{{ $s->c_name }}</span>@endif
            </td>
            @allbranches<td>{{ $s->branch?->name }}</td>@endallbranches
            <td>
              {{ $s->school->name ?? '-' }}@if ($s->level) <span class="tb-dot">·</span> {{ $s->levelName() }}@endif
            </td>
            <td>{{ $s->class }}</td>
            <td>
              <span class="d-block">{{ $s->parent_name }}</span>
              @if ($s->parent_contact)<span class="tb-cell-sub">{{ $s->parent_contact }}</span>@endif
            </td>
            <td class="text-nowrap">
              <span class="tb-svc-chips">
                @foreach ($services as $svc => [$icon, $name])
                  <form method="POST" action="{{ route('student.service', $s) }}" class="d-inline" data-q="{{ $s->{$svc} ? __('Stop :service for :name? Unpaid bills update.', ['service' => $name, 'name' => $s->name]) : __('Start :service for :name? Unpaid bills update.', ['service' => $name, 'name' => $s->name]) }}" onsubmit="return confirm(this.dataset.q)">
                    @csrf<input type="hidden" name="service" value="{{ $svc }}">
                    <button class="tb-svc tb-svc-{{ $svc }} {{ $s->{$svc} ? 'is-on' : 'is-off' }}" title="{{ $name }}: {{ $s->{$svc} ? __('on') : __('off') }}" aria-label="{{ $name }} · {{ $s->name }}: {{ $s->{$svc} ? __('on') : __('off') }}" aria-pressed="{{ $s->{$svc} ? 'true' : 'false' }}"><i class="fa-solid {{ $icon }}"></i></button>
                  </form>
                @endforeach
                @if ($s->oneToOneClasses->isNotEmpty())
                  <span class="tb-svc tb-svc-one_to_one is-on" title="{{ __('1-to-1') }}: {{ $s->oneToOneClasses->count() }}" aria-label="{{ __('1-to-1') }}: {{ $s->oneToOneClasses->count() }}" role="img"><i class="fa-solid {{ \App\Support\Ui::icon('one_to_one') }}"></i>@if ($s->oneToOneClasses->count() > 1)<small>{{ $s->oneToOneClasses->count() }}</small>@endif</span>
                @endif
                @if ($s->secondaryCount)
                  <span class="tb-svc tb-svc-secondary is-on" title="{{ __('Secondary') }}: {{ $s->secondaryCount }}" aria-label="{{ __('Secondary') }}: {{ $s->secondaryCount }}" role="img"><i class="fa-solid {{ \App\Support\Ui::icon('secondary') }}"></i>@if ($s->secondaryCount > 1)<small>{{ $s->secondaryCount }}</small>@endif</span>
                @endif
              </span>
            </td>
            <td class="text-end" data-order="{{ $s->charges['total'] }}">{{ $s->charges['total'] ? 'RM '.number_format($s->charges['total'], 2) : '-' }}</td>
            <td data-order="{{ $s->is_active ? 0 : 1 }}"><x-status :value="$s->is_active ? 'active' : 'inactive'" :label="$s->is_active ? __('Active') : __('Inactive')" /></td>
            <td class="text-end"><x-actions><a href="{{ route('student.show', $s) }}" title="{{ __('View') }}" aria-label="{{ __('View') }} {{ $s->name }}"><i class="fa-regular fa-eye"></i></a><a href="{{ route('student.edit', $s) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} {{ $s->name }}"><i class="fa-solid fa-pencil"></i></a></x-actions></td>
          </tr>
        @endforeach
      </tbody>
    </table>
    </div>
  </div>
  {{-- What the service chips mean. --}}
  <div class="tb-card-foot tb-svc-legend">
    @foreach ($serviceNames as $svc => $name)
      <span><span class="tb-svc tb-svc-{{ $svc }} is-on" aria-hidden="true"><i class="fa-solid {{ \App\Support\Ui::icon($svc) }}"></i></span>{{ $name }}</span>
    @endforeach
    <span><span class="tb-svc is-off" aria-hidden="true"><i class="fa-solid {{ \App\Support\Ui::icon('daycare') }}"></i></span>{{ __('Grey = off. Tap a chip to switch it on or off.') }}</span>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#student-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@endsection
