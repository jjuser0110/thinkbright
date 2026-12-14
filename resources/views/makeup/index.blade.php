@extends('layouts.app')

@section('title', __('Make-up Classes'))

@section('body')
<x-page-header :title="__('Make-up Classes')" :subtitle="__('Lessons missed because the teacher is on leave, or the student was marked Absent / On leave, are listed here by themselves.')" />

{{-- Counts per status (already loaded for the tabs); a card opens that list. --}}
<div class="tb-stats mb-4">
  @foreach ([
    'waiting' => ['fa-hourglass-half', __('Waiting to arrange')],
    'scheduled' => ['fa-calendar-check', __('Scheduled')],
    'done' => ['fa-circle-check', __('Done')],
    'skipped' => ['fa-circle-xmark', __('Cancelled')],
  ] as $key => [$icon, $label])
    <x-stat-card :icon="$icon" :label="$label" :value="$counts[$key] ?? 0" :href="route('makeup.index', ['status' => $key])" :active="$status === $key" />
  @endforeach
</div>

{{-- Status tabs --}}

<nav class="tb-tabs" aria-label="{{ __('Status') }}">
  @foreach (\App\Models\MakeupLesson::STATUSES + ['all' => 'All'] as $key => $label)
    <a href="{{ route('makeup.index', ['status' => $key]) }}" class="{{ $status === $key ? 'active' : '' }}" @if ($status === $key) aria-current="page" @endif>
      {{ __($label) }}@if ($key !== 'all' && ($counts[$key] ?? 0)) <span class="tb-tab-count">{{ $counts[$key] }}</span>@endif
    </a>
  @endforeach
</nav>

<x-filter-row table="#makeup-table" :placeholder="__('Search student, class or reason...')" />

<div class="card">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Make-up Classes') }}</h2>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="makeup-table" class="table table-striped align-middle tb-list mb-0">
        <thead>
          <tr>
            <th>{{ __('Student') }}</th>
            <th>{{ __('Missed lesson') }}</th>
            <th>{{ __('Reason') }}</th>
            <th>{{ __('Make-up') }}</th>
            <th>{{ __('Status') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($lessons as $m)
            @php $class = $m->oneToOneClass; @endphp
            <tr>
              <td><span class="tb-cell-title">{{ $m->student?->name }}</span><span class="tb-cell-sub">{{ $class->subject }}</span></td>
              <td class="text-sm text-nowrap">{{ $m->missed_date->format('D d M') }} · {{ $class->timeRange() }}<br><span class="text-xs text-secondary">{{ $class->teacher?->name }}</span></td>
              <td class="text-sm">{{ $m->reasonLabel() }}</td>
              <td class="text-sm">
                @if ($m->plan === 'none')
                  <span class="text-secondary">{{ __('Cancelled') }}</span>
                @elseif ($m->plan)
                  {{ $m->plan === 'cover' ? __('Cover teacher') : $m->makeup_date->format('D d M') }} · {{ $m->timeRange() }}
                  <br><span class="text-xs text-secondary">{{ $m->teacher?->name }}</span>
                @else
                  <span class="text-secondary">—</span>
                @endif
                @if ($m->note)<br><span class="text-xs text-secondary">{{ $m->note }}</span>@endif
                @if ($m->plan === 'none' && $m->deduct_amount)<br><span class="text-xs text-warning">{{ __('Deduct RM:amount from :month bill', ['amount' => number_format($m->deduct_amount, 2), 'month' => $m->apply_month]) }}</span>
                @elseif ($m->plan === 'makeup' && $m->apply_month)<br><span class="text-xs text-info">{{ __('Replacement in :month', ['month' => $m->apply_month]) }}</span>@endif
              </td>
              <td class="text-sm"><span class="tb-pill tb-pill-mu-{{ $m->status }}">{{ $m->statusLabel() }}</span>
                @if ($m->attendance === 'present')<br><span class="text-xs text-success">{{ __('Student came') }}</span>@endif
              </td>
              <td class="text-end text-nowrap">
                <a href="{{ route('makeup.edit', $m) }}" class="btn btn-sm mb-0 {{ $m->status === 'waiting' ? 'btn-primary' : 'btn-outline-secondary' }}">
                  @if ($m->status === 'waiting')<i class="fa-solid fa-plus me-1"></i>@endif{{ $m->status === 'waiting' ? __('Arrange') : __('Change') }}
                </a>
                @if (in_array($m->status, ['scheduled', 'done'], true))
                  <form method="POST" action="{{ route('makeup.done', $m) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm mb-0 {{ $m->status === 'done' ? 'btn-outline-secondary' : 'bg-gradient-success' }}">
                      {{ $m->status === 'done' ? __('Undo done') : __('Mark done') }}
                    </button>
                  </form>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="mt-3">{{ $lessons->links('pagination::bootstrap-5') }}</div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#makeup-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('Nothing here.')]]])
@endsection
