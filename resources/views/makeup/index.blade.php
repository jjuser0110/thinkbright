@extends('layouts.app')

@section('title', __('Make-up Classes'))

@section('body')
@php $keep = array_filter(['status' => $status, 'type' => $type, 'reason' => $reason, 'month' => $month?->format('Y-m'), 'leave' => $leave?->id]); @endphp
<x-page-header :title="__('Make-up Classes')" :subtitle="__('1-to-1 and secondary lessons missed because the teacher is on leave, or marked Absent / On leave / Cancelled, are listed here by themselves.')" />

{{-- Counts per status (already loaded for the tabs); a card opens that list. --}}
<div class="tb-stats mb-4">
  @foreach ([
    'waiting' => ['fa-hourglass-half', __('To arrange')],
    'scheduled' => ['fa-calendar-check', __('Arranged')],
    'done' => ['fa-circle-check', __('Done')],
    'skipped' => ['fa-circle-xmark', __('No make-up')],
  ] as $key => [$icon, $label])
    <x-stat-card :icon="$icon" :label="$label" :value="$counts[$key] ?? 0" :href="route('makeup.index', ['status' => $key] + $keep)" :active="$status === $key" />
  @endforeach
</div>

{{-- Status tabs --}}

<nav class="tb-tabs" aria-label="{{ __('Status') }}">
  @foreach (\App\Models\MakeupLesson::STATUSES + ['all' => 'All'] as $key => $label)
    <a href="{{ route('makeup.index', ['status' => $key] + $keep) }}" class="{{ $status === $key ? 'active' : '' }}" @if ($status === $key) aria-current="page" @endif>
      {{ __($label) }}@if ($key !== 'all' && ($counts[$key] ?? 0)) <span class="tb-tab-count">{{ $counts[$key] }}</span>@endif
    </a>
  @endforeach
</nav>

@if ($leave)
  <div class="alert alert-light border d-flex justify-content-between align-items-center py-2 text-sm">
    <span><i class="fa-solid fa-filter me-1"></i>{{ __('Lessons missed because of the leave of :name (:dates)', ['name' => $leave->student?->name, 'dates' => $leave->dateRange()]) }}</span>
    <a href="{{ route('makeup.index', \Illuminate\Support\Arr::except($keep, 'leave')) }}">{{ __('Show all') }}</a>
  </div>
@endif
<x-filter-row table="#makeup-table" :placeholder="__('Search student, class or reason...')">
  @if ($hasSecondary)
    <div class="btn-group btn-group-sm tb-seg" role="group" aria-label="{{ __('Class type') }}">
      @foreach (['all' => __('All'), 'one_to_one' => __('1-to-1'), 'secondary' => __('Secondary')] as $key => $label)
        <a href="{{ route('makeup.index', ['type' => $key] + $keep) }}" class="btn mb-0 {{ $type === $key ? 'is-on' : '' }}" @if ($type === $key) aria-current="page" @endif>{{ $label }}</a>
      @endforeach
    </div>
  @endif
  <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
    @foreach (\Illuminate\Support\Arr::only($keep, ['status', 'type', 'leave']) as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
    <select name="reason" class="form-select form-select-sm w-auto" onchange="this.form.submit()" aria-label="{{ __('Reason') }}">
      <option value="">{{ __('All reasons') }}</option>
      @foreach (\App\Models\MakeupLesson::REASON_TAGS as $key => [$label])<option value="{{ $key }}" @selected($reason === $key)>{{ __($label) }}</option>@endforeach
    </select>
    <input type="month" name="month" class="form-control form-control-sm w-auto" value="{{ $month?->format('Y-m') }}" onchange="this.form.submit()" aria-label="{{ __('Month') }}">
    @if ($reason || $month)<a href="{{ route('makeup.index', \Illuminate\Support\Arr::except($keep, ['reason', 'month'])) }}" class="btn btn-sm btn-link mb-0">{{ __('Clear') }}</a>@endif
  </form>
</x-filter-row>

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
              <td><span class="tb-cell-title">{{ $m->student?->name }}</span><span class="tb-cell-sub">@include('layouts.partials.class_tag') {{ $class->subject }}</span></td>
              <td class="text-sm text-nowrap">{{ $m->missed_date->format('D d M') }} · {{ $class->timeRange() }}<br><span class="text-xs text-secondary">{{ $class->teacher?->name }}</span></td>
              <td class="text-sm">@include('makeup._reason_tag', ['reason' => $m->reason])</td>
              <td class="text-sm">
                @if ($m->plan === 'none')
                  <span class="text-secondary">{{ __('No make-up') }}</span>
                @elseif ($m->plan)
                  {{ $m->plan === 'cover' ? __('Cover teacher') : $m->makeup_date->format('D d M') }} · {{ $m->timeRange() }}
                  <br><span class="text-xs text-secondary">{{ $m->teacher?->name }}</span>
                @else
                  <span class="text-secondary">—</span>
                @endif
                @if ($m->note)<br><span class="text-xs text-secondary">{{ $m->note }}</span>@endif
                @if ($m->plan === 'none' && $m->deduct_amount && ! $m->alreadyOffBill())<br><span class="text-xs text-warning">{{ __('Deduct RM:amount from :month bill', ['amount' => number_format($m->deduct_amount, 2), 'month' => $m->apply_month]) }}</span>
                @elseif ($m->plan === 'makeup' && $m->apply_month)<br><span class="text-xs text-info">{{ __('Replacement in :month', ['month' => $m->apply_month]) }}</span>@endif
              </td>
              <td class="text-sm"><span class="tb-pill tb-pill-mu-{{ $m->status }}">{{ $m->statusLabel() }}</span>
                @if ($m->attendance === 'present')<br><span class="text-xs text-success">{{ __('Student came') }}@if ($m->markedBy) · {{ $m->markedBy->name }}@endif</span>
                @elseif ($m->status === 'done')<br><span class="text-xs text-warning">{{ __('Attendance not marked: no commission yet. Press Undo done, then mark it.') }}</span>@endif
              </td>
              <td class="text-end text-nowrap">
                <a href="{{ route('makeup.edit', $m) }}" class="btn btn-sm mb-0 {{ $m->status === 'waiting' ? 'btn-primary' : 'btn-outline-secondary' }}">
                  @if ($m->status === 'waiting')<i class="fa-solid fa-plus me-1"></i>@endif{{ $m->status === 'waiting' ? __('Arrange') : __('Change') }}
                </a>
                @if ($m->status === 'done' || ($m->status === 'scheduled' && $m->canBeMarked()))
                  <form method="POST" action="{{ route('makeup.done', $m) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm mb-0 {{ $m->status === 'done' ? 'btn-outline-secondary' : 'bg-gradient-success' }}">
                      {{ $m->status === 'done' ? __('Undo done') : __('Student came') }}
                    </button>
                  </form>
                  @if ($m->status === 'scheduled')
                    <form method="POST" action="{{ route('makeup.attend', $m) }}" class="d-inline">
                      @csrf
                      <input type="hidden" name="attendance" value="absent">
                      <button type="submit" class="btn btn-sm mb-0 btn-outline-danger">{{ __('Did not come') }}</button>
                    </form>
                  @endif
                @endif
              </td>
            </tr>
          @endforeach
          @foreach ($secondary as $m)
            @include('makeup._secondary_row', ['m' => $m])
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="mt-3">{{ $lessons->links('pagination::bootstrap-5') }}</div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#makeup-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('Nothing here.')]]])
@include('layouts.partials.keep_scroll')
@endsection
