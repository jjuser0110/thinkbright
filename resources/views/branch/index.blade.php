@extends('layouts.app')

@section('title', __('Branches'))

@section('body')
<div class="card">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h6 class="mb-0">{{ __('Branches') }}</h6>
    <div class="d-flex gap-2">
      <a href="{{ route('branch.performance') }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-chart-column me-1"></i>{{ __('Performance') }}</a>
      <a href="{{ route('branch.transfer') }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-right-left me-1"></i>{{ __('Transfer') }}</a>
      <a href="{{ route('branch.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Branch') }}</a>
    </div>
  </div>
  <div class="card-body">
    <table id="branch-table" class="table table-striped align-middle">
      <thead>
        <tr>
          <th>{{ __('Name') }}</th>
          <th>{{ __('Code') }}</th>
          <th>{{ __('Phone') }}</th>
          <th class="text-center">{{ __('Admins') }}</th>
          <th class="text-center">{{ __('Teachers') }}</th>
          <th class="text-center">{{ __('Active students') }}</th>
          <th>{{ __('Status') }}</th>
          <th class="no-sort"></th>
        </tr>
      </thead>
      <tbody>
        @foreach ($branches as $b)
          <tr>
            <td><a href="{{ route('branch.show', $b) }}" class="font-weight-bold">{{ $b->name }}</a>
              @if ($b->address)<div class="text-xs text-secondary">{{ $b->address }}</div>@endif</td>
            <td>{{ $b->code }}</td>
            <td>{{ $b->phone }}</td>
            <td class="text-center">{{ $counts[$b->id]['admins'] }}</td>
            <td class="text-center">{{ $counts[$b->id]['teachers'] }}</td>
            <td class="text-center">{{ $counts[$b->id]['students'] }}</td>
            <td>{!! $b->is_active ? '<span class="tb-yes">'.e(__('Active')).'</span>' : '<span class="text-danger">'.e(__('Inactive')).'</span>' !!}</td>
            <td class="text-end text-nowrap">
              <a href="{{ route('branch.show', $b) }}" class="text-body me-2" title="{{ __('Open') }}"><i class="fa-solid fa-eye"></i></a>
              <a href="{{ route('branch.edit', $b) }}" class="text-body" title="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#branch-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@endsection
