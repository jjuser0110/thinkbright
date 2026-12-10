@extends('layouts.app')

@section('title', __('Staff & Teachers'))

@section('body')
<x-page-header :title="__('Staff & Teachers')">
  <a href="{{ route('user.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Teacher') }}</a>
</x-page-header>
<form method="POST" action="{{ route('user.handling_percent') }}" class="card mb-4">
  @csrf
  <div class="card-body py-3 d-flex flex-wrap gap-3 align-items-center">
    <label class="form-label mb-0" for="handling_commission_percent"><i class="fa-solid fa-user-tie me-1"></i>{{ __('Handling teacher commission (%)') }}</label>
    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" style="width:6rem" id="handling_commission_percent" name="handling_commission_percent" value="{{ old('handling_commission_percent', \App\Support\Commission::handlingPercent()) }}" required>
    <button type="submit" class="btn btn-sm btn-outline-primary mb-0">{{ __('Save') }}</button>
    <span class="tb-help mt-0">{{ __('% of the teaching teacher\'s commission for each completed lesson (10%: RM27.50 → RM2.75).') }}</span>
  </div>
</form>
<div class="card">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <h6 class="tb-card-title">{{ __('Teachers') }}</h6>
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
          <th class="text-end">{{ __('Basic salary') }}</th>
          <th class="text-center">{{ __('Annual leave') }}</th>
          <th class="text-center">{{ __('Sick leave') }}</th>
          <th>{{ __('Status') }}</th>
          <th class="no-sort"></th>
        </tr>
      </thead>
      <tbody>
        @foreach ($user as $c)
          <tr>
            <td>{{ $c->name }} @if ($c->role === 'admin')<span class="badge bg-gradient-secondary ms-1">{{ __('Admin') }}</span>@endif</td>
            @allbranches<td>{{ $c->branch?->name }}</td>@endallbranches
            <td>{{ $c->username }}</td>
            <td>{{ $c->contact }}</td>
            <td>{{ $c->handlingTeacher?->name }}</td>
            <td class="text-sm">@if ($names = $handles[$c->id] ?? null)<a href="{{ route('user.handling', $c) }}" title="{{ __('Teachers handled') }}">{{ $names->implode(', ') }}</a>@endif</td>
            <td class="text-end">{{ is_null($c->basic_salary) ? '' : number_format($c->basic_salary, 2) }}</td>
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
