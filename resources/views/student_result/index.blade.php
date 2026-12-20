@extends('layouts.app')

@section('title', __('Student results'))

@section('body')
<x-page-header :title="__('Student results')" :subtitle="__('School results of each student. Add one after every exam; the old ones stay.')" />
<x-filter-row table="#results-table" :placeholder="__('Search by name, school...')" />

<div class="card">
  <div class="card-body">
    <div class="table-responsive">
      <table id="results-table" class="table table-striped align-middle tb-list mb-0">
        <thead>
          <tr>
            <th>{{ __('Name') }}</th>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('School & level') }}</th>
            <th>{{ __('Last result') }}</th>
            <th class="text-end">{{ __('Times') }}</th>
            <th class="no-sort text-end">{{ __('Action') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($students as $s)
            @php $mine = $results[$s->id] ?? collect(); $last = $mine->last(); @endphp
            <tr>
              <td data-order="{{ $s->name }}"><a href="{{ route('student_result.show', $s) }}" class="tb-cell-title">{{ $s->name }}</a>@if ($s->c_name)<span class="tb-cell-sub">{{ $s->c_name }}</span>@endif</td>
              @allbranches<td>{{ $s->branch?->name }}</td>@endallbranches
              <td>{{ $s->school?->name ?? '-' }}@if ($s->level) <span class="tb-dot">·</span> {{ __('Year') }} {{ $s->level }}@endif</td>
              <td data-order="{{ $last?->month->format('Y-m') }}">@if ($last){{ $last->label() }}@if ($last->exam)<span class="tb-cell-sub">{{ $last->exam }}</span>@endif @else<span class="text-secondary">—</span>@endif</td>
              <td class="text-end">{{ $mine->count() ?: '' }}</td>
              <td class="text-end"><x-actions><a href="{{ route('student_result.show', $s) }}" title="{{ __('View') }}" aria-label="{{ __('View') }} {{ $s->name }}"><i class="fa-regular fa-eye"></i></a><a href="{{ route('student_result.create', $s) }}" title="{{ __('Add result') }}" aria-label="{{ __('Add result') }} {{ $s->name }}"><i class="fa-solid fa-plus"></i></a></x-actions></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#results-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@endsection
