@extends('layouts.app')

@section('title', __('Staff & Teachers'))

@section('body')
<x-page-header :title="__('Staff & Teachers')" :subtitle="__('Teacher and admin accounts, who handles whom, and leave left this year.')">
  <a href="{{ route('user.create') }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Teacher') }}</a>
</x-page-header>
{{-- Counts of the list below. --}}
<div class="tb-stats mb-4">
  <x-stat-card icon="staff" :label="__('Active staff')" :value="$user->where('is_active', true)->count()" :sub="__(':n inactive', ['n' => $user->where('is_active', false)->count()])" />
  <x-stat-card icon="classes" :label="__('Teachers')" :value="$user->where('is_active', true)->where('role', '!=', 'admin')->count()" />
  <x-stat-card icon="fa-user-shield" :label="__('Admins')" :value="$user->where('is_active', true)->where('role', 'admin')->count()" />
</div>
<x-filter-row table="#teacher-table" :placeholder="__('Search name, username or contact...')" />
{{-- Handling teacher commission (%) is set on the Fee Setting page. --}}
<div class="card">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Teachers') }}</h2>
  </div>
  <div class="card-body">
    <table id="teacher-table" class="table table-striped align-middle tb-list mb-0">
      <thead>
        <tr>
          <th>{{ __('Name') }}</th>
          @allbranches<th>{{ __('Branch') }}</th>@endallbranches
          <th>{{ __('Username') }}</th>
          <th>{{ __('Contact') }}</th>
          <th>{{ __('Handling teacher') }}</th>
          <th>{{ __('Handles') }}</th>
          @superadmin<th class="text-end">{{ __('Basic salary') }}</th>@endsuperadmin
          <th class="text-center">{{ __('Annual leave') }}</th>
          <th class="text-center">{{ __('Sick leave') }}</th>
          <th>{{ __('Status') }}</th>
          <th class="no-sort text-end">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($user as $c)
          <tr>
            <td data-order="{{ $c->name }}"><span class="tb-cell-title d-inline">{{ $c->name }}</span> @if ($c->role === 'admin')<span class="tb-status tb-status-info ms-1">{{ __('Admin') }}</span>@endif</td>
            @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
            <td>{{ $c->username }}</td>
            <td>{{ $c->contact }}</td>
            <td>{{ $c->handlingTeacher?->name }}</td>
            <td class="text-sm">@if ($names = $handles[$c->id] ?? null)<a href="{{ route('user.handling', $c) }}" title="{{ __('Teachers handled') }}">{{ $names->implode(', ') }}</a>@endif</td>
            @superadmin<td class="text-end">{{ is_null($c->basic_salary) ? '' : number_format($c->basic_salary, 2) }}</td>@endsuperadmin
            <td class="text-center">
              @if (method_exists($c, 'leaveBalance'))
                {{ $c->leaveBalance('annual') }} / {{ $c->leaveEntitlement('annual') }}
              @else
                {{ $c->no_of_annual_leave }}
              @endif
            </td>
            <td class="text-center">
              @if (method_exists($c, 'leaveBalance'))
                {{ $c->leaveBalance('sick') }} / {{ (int) $c->no_of_sick_leave }}
              @else
                {{ $c->no_of_sick_leave }}
              @endif
            </td>
            <td data-order="{{ $c->is_active ? 0 : 1 }}"><x-status :value="$c->is_active ? 'active' : 'inactive'" :label="$c->is_active ? __('Active') : __('Inactive')" /></td>
            <td class="text-end">
              <x-actions>
                <a href="#" data-teacher-week="{{ $c->id }}" data-name="{{ $c->name }}" title="{{ __('Weekly calendar') }}" aria-label="{{ __('Weekly calendar') }}"><i class="fa-regular fa-calendar"></i></a>
                <a href="{{ route('user.edit', $c) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
                @unless ($c->is(auth()->user()))
                  <a href="{{ route('user.destroy', $c) }}" class="tb-act-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}" data-confirm="{{ __('Are you sure you want to delete?') }}"><i class="fas fa-trash-alt"></i></a>
                @endunless
              </x-actions>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#teacher-table', 'options' => ['columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@include('one_to_one._calendar')
@push('scripts')
<script>
  // Read-only week of one teacher: classes, make-ups and leave; empty cells are free time.
  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-teacher-week]');
    if (!a) return;
    e.preventDefault();
    tbCalendar.open({ week: true, readOnly: true, teacherId: a.dataset.teacherWeek, teacherName: a.dataset.name, from: '{{ today()->toDateString() }}',
      chosen: function () { return {}; }, pick: function () {} });
  });
</script>
@endpush
@endsection
