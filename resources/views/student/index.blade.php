@extends('layouts.app')

@section('title', __('Students'))

@push('styles')
<style>
  #student-table td, #student-table th { padding: .5rem !important; font-size: .8rem !important; }
  .tb-svc { background: none; border: 0; padding: 0 .2rem; cursor: pointer; }
  .tb-tile { flex: 1 1 170px; text-decoration: none; }
  .tb-tile.active .card { box-shadow: 0 0 0 2px #cb0c9f; }
</style>
@endpush

@section('body')
<x-page-header :title="__('Students')" :subtitle="__('Tap a tile to show only those students. Tap a service icon in the list to switch it on or off.')">
  <a href="{{ route('student.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Student') }}</a>
</x-page-header>
{{-- Tiles count active students per service; clicking one shows only those students. --}}
<div class="d-flex flex-wrap gap-3 mb-4">
  @foreach ([
    ['daycare', 'fa-child-reaching', __('Daycare students'), $totals['daycare']],
    ['bath_lunch', 'fa-utensils', __('Bath & lunch students'), $totals['bath_lunch']],
    ['transport', 'fa-van-shuttle', __('Transport students'), $totals['transport']],
    ['one_to_one', 'fa-user', __('1-to-1 students'), $totals['one_to_one']],
    [null, 'fa-sack-dollar', __('Monthly total'), 'RM '.number_format($totals['amount'], 2)],
  ] as [$key, $icon, $label, $value])
    <a href="{{ $key && $service !== $key ? route('student.index', ['service' => $key]) : route('student.index') }}" class="tb-tile {{ $key && $service === $key ? 'active' : '' }}">
      <div class="card"><div class="card-body p-3 d-flex align-items-center">
        <div class="icon icon-shape bg-gradient-primary shadow text-center border-radius-md me-3 d-flex align-items-center justify-content-center"><i class="fa-solid {{ $icon }} text-white"></i></div>
        <div><p class="text-sm mb-0 text-secondary">{{ $label }}</p><h5 class="font-weight-bolder mb-0 text-dark">{{ $value }}</h5></div>
      </div></div>
    </a>
  @endforeach
</div>
<div class="card">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Students') }}@if ($service) <span class="badge bg-gradient-primary ms-1">{{ ['daycare' => __('Daycare'), 'bath_lunch' => __('Bath & lunch'), 'transport' => __('Transport'), 'one_to_one' => __('1-to-1')][$service] }}</span> <a href="{{ route('student.index') }}" class="text-xs">{{ __('Show all') }}</a>@endif</h2>
  </div>
  <div class="card-body">
    <table id="student-table" class="table table-striped align-middle tb-list mb-0">
      <thead>
        <tr>
          <th>{{ __('Name') }}</th>
          <th>{{ __('Chinese Name') }}</th>
          @allbranches<th>{{ __('Branch') }}</th>@endallbranches
          <th>{{ __('School') }}</th>
          <th>{{ __('Level') }}</th>
          <th>{{ __('Class') }}</th>
          <th>{{ __('Parent') }}</th>
          <th>{{ __('Parent Contact') }}</th>
          <th class="text-center" title="{{ __('Click to switch on / off') }}">{{ __('Services') }}</th>
          <th class="text-end">{{ __('Total / month') }}</th>
          <th>{{ __('Status') }}</th>
          <th class="no-sort"></th>
        </tr>
      </thead>
      <tbody>
        @foreach ($student as $s)
          <tr>
            <td><a href="{{ route('student.show', $s) }}" class="font-weight-bold">{{ $s->name }}</a></td>
            <td>{{ $s->c_name }}</td>
            @allbranches<td>{{ $s->branch?->name }}</td>@endallbranches
            <td>{{ $s->school->name ?? '' }}</td>
            <td>{{ $s->level }}</td>
            <td>{{ $s->class }}</td>
            <td>{{ $s->parent_name }}</td>
            <td>{{ $s->parent_contact }}</td>
            <td class="text-center text-nowrap">
              @foreach (['daycare' => ['fa-child-reaching', __('Daycare')], 'bath_lunch' => ['fa-utensils', __('Bath & lunch')], 'transport' => ['fa-van-shuttle', __('Transport')]] as $svc => [$icon, $name])
                <form method="POST" action="{{ route('student.service', $s) }}" class="d-inline" data-q="{{ $s->{$svc} ? __('Stop :service for :name? Unpaid bills update.', ['service' => $name, 'name' => $s->name]) : __('Start :service for :name? Unpaid bills update.', ['service' => $name, 'name' => $s->name]) }}" onsubmit="return confirm(this.dataset.q)">
                  @csrf<input type="hidden" name="service" value="{{ $svc }}">
                  <button class="tb-svc" title="{{ $name }}: {{ $s->{$svc} ? __('on') : __('off') }}" aria-label="{{ $name }} · {{ $s->name }}"><i class="fa-solid {{ $icon }} {{ $s->{$svc} ? 'tb-yes' : 'tb-no' }}"></i></button>
                </form>
              @endforeach
              @if ($s->oneToOneClasses->isNotEmpty())<i class="fa-solid fa-user tb-yes ms-1" title="{{ __('1-to-1') }}: {{ $s->oneToOneClasses->count() }}"></i>@endif
            </td>
            <td class="text-end" data-order="{{ $s->charges['total'] }}">{{ $s->charges['total'] ? number_format($s->charges['total'], 2) : '-' }}</td>
            <td data-order="{{ $s->is_active ? 0 : 1 }}"><x-status :value="$s->is_active ? 'active' : 'inactive'" :label="$s->is_active ? __('Active') : __('Inactive')" /></td>
            <td class="text-end"><x-actions><a href="{{ route('student.show', $s) }}" title="{{ __('View') }}" aria-label="{{ __('View') }} {{ $s->name }}"><i class="fas fa-eye"></i></a><a href="{{ route('student.edit', $s) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} {{ $s->name }}"><i class="fas fa-pencil-alt"></i></a></x-actions></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#student-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@endsection
