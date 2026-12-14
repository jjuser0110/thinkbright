@extends('layouts.app')

@section('title', __('Branches'))

@section('body')
<x-page-header :subtitle="__('Each branch\'s name, address and who works there.')" :title="__('Branches')">
  <a href="{{ route('branch.performance') }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-chart-column me-1"></i>{{ __('Performance') }}</a>
  <a href="{{ route('branch.transfer') }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-right-left me-1"></i>{{ __('Transfer') }}</a>
  <a href="{{ route('branch.create') }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Branch') }}</a>
</x-page-header>
<x-filter-row table="#branch-table" />
<div class="card">
  <div class="card-body">
    <table id="branch-table" class="table table-striped align-middle tb-list mb-0">
      <thead>
        <tr>
          <th>{{ __('Name') }}</th>
          <th>{{ __('Code') }}</th>
          <th>{{ __('Phone') }}</th>
          <th class="text-center">{{ __('Admins') }}</th>
          <th class="text-center">{{ __('Teachers') }}</th>
          <th class="text-center">{{ __('Active students') }}</th>
          <th>{{ __('Status') }}</th>
          <th class="no-sort text-end">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($branches as $b)
          <tr>
            <td><a href="{{ route('branch.show', $b) }}" class="font-weight-bold">{{ $b->name }}</a>
              <div class="text-xs text-secondary">{{ $b->displayName() }}</div></td>
            <td>{{ $b->code }}</td>
            <td>{{ $b->phone }}</td>
            <td class="text-center">{{ $counts[$b->id]['admins'] }}</td>
            <td class="text-center">{{ $counts[$b->id]['teachers'] }}</td>
            <td class="text-center">{{ $counts[$b->id]['students'] }}</td>
            <td><x-status :value="$b->is_active ? 'active' : 'inactive'" :label="$b->is_active ? __('Active') : __('Inactive')" /></td>
            <td class="text-end">
              <x-actions>
                <a href="{{ route('branch.show', $b) }}" title="{{ __('Open') }}" aria-label="{{ __('Open') }}"><i class="fa-solid fa-eye"></i></a>
                <a href="{{ route('branch.edit', $b) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="fas fa-pencil-alt"></i></a>
              </x-actions>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#branch-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@endsection
