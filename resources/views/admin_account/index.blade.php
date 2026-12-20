@extends('layouts.app')

@section('title', __('Admins'))

@section('body')
<x-page-header :title="__('Admins')" :subtitle="__('Logins for the people who manage the branches.')">
  <a href="{{ route('admin_account.create') }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Admin') }}</a>
</x-page-header>
<x-filter-row table="#admin-table" :placeholder="__('Search...')" />
<div class="card">
  <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Admins') }}</h2></div>
  <div class="card-body">
    <table id="admin-table" class="table table-striped align-middle tb-list mb-0">
      <thead>
        <tr>
          <th>{{ __('Name') }}</th>
          <th>{{ __('Username') }}</th>
          <th>{{ __('Branches') }}</th>
          <th>{{ __('Status') }}</th>
          <th class="no-sort text-end">{{ __('Action') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($admins as $a)
          <tr>
            <td><a href="{{ route('admin_account.edit', $a->id) }}" class="tb-cell-title d-inline">{{ $a->name }}</a></td>
            <td>{{ $a->username }}</td>
            <td>{{ collect($a->branchIds())->map(fn ($id) => $branches[$id] ?? null)->filter()->sort()->implode(', ') }}</td>
            <td data-order="{{ $a->is_active ? 0 : 1 }}"><x-status :value="$a->is_active ? 'active' : 'inactive'" :label="$a->is_active ? __('Active') : __('Inactive')" /></td>
            <td class="text-end">
              <x-actions>
                <a href="{{ route('admin_account.edit', $a->id) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} {{ $a->name }}"><i class="fas fa-pencil-alt"></i></a>
              </x-actions>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#admin-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@endsection
