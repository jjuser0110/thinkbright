@extends('layouts.app')

@section('title', __('Attendance'))

@php
  $statusColor = \App\Models\ClassAttendance::COLORS;
@endphp

@section('body')
@php
  $attStatus = $rows->map(fn ($r) => $r['marked']->first()?->status);
  $attN = fn (array $st) => $attStatus->filter(fn ($v) => in_array($v, $st, true))->count();
@endphp
<x-page-header :title="__('Attendance')" :subtitle="__('1-to-1 classes').' · '.__($month->format('F')).' '.$month->format('Y').' · '.__(':n lesson(s)', ['n' => $rows->count()]).($notMarked ? ' · '.__(':count not marked', ['count' => $notMarked]) : '')" />

{{-- Summary pills (same as daycare attendance). --}}
<div class="tb-att-pills">
  <span class="tb-att-pill is-present"><i class="fa-solid fa-check"></i>{{ __('Attended') }} <strong>{{ $attN(['present', 'late']) }}/{{ $rows->count() }}</strong></span>
  <span class="tb-att-pill is-absent"><i class="fa-solid fa-xmark"></i>{{ __('Absent') }} <strong>{{ $attN(['absent']) }}</strong></span>
  <span class="tb-att-pill is-leave"><i class="fa-solid fa-calendar-minus"></i>{{ __('On leave') }} <strong>{{ $attN(['leave']) }}</strong></span>
  <span class="tb-att-pill is-cancelled"><i class="fa-solid fa-ban"></i>{{ __('Cancelled') }} <strong>{{ $attN(['cancelled']) }}</strong></span>
  <span class="tb-att-pill"><i class="fa-solid fa-users"></i>{{ __('Total') }} <strong>{{ $rows->count() }}</strong></span>
</div>

<x-filter-row table="#att-sessions">
  <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
    <input type="month" class="form-control form-control-sm w-auto" id="month" name="month" value="{{ $month->format('Y-m') }}" aria-label="{{ __('Month') }}" onchange="this.form.submit()">
    <select class="form-select form-select-sm w-auto" id="teacher_id" name="teacher_id" aria-label="{{ __('Teacher') }}" onchange="this.form.submit()">
      <option value="">{{ __('All teachers') }}</option>
      @foreach ($teachers as $t)
        <option value="{{ $t->id }}" @selected($teacherId == $t->id)>{{ $t->name }}</option>
      @endforeach
    </select>
    <select class="form-select form-select-sm w-auto" id="show" name="show" aria-label="{{ __('Show') }}" onchange="this.form.submit()">
      <option value="all" @selected($show === 'all')>{{ __('All classes') }}</option>
      <option value="not_marked" @selected($show === 'not_marked')>{{ __('Not marked only') }}</option>
    </select>
    <button type="submit" class="btn btn-sm btn-primary mb-0">{{ __('Show') }}</button>
  </form>
</x-filter-row>
<div class="row g-4">
  <div class="col-12">
    <div class="card">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('Classes') }} <span class="text-secondary fw-normal">· {{ __($month->format('F')) }} {{ $month->format('Y') }}</span></h2>
        @if ($notMarked)
          <span class="badge bg-warning">{{ __(':count not marked', ['count' => $notMarked]) }}</span>
        @endif
      </div>
      <div class="card-body p-0 table-responsive">
        <table class="table align-middle tb-list mb-0 tb-stack-sm" id="att-sessions">
          <thead>
            <tr>
              <th>{{ __('Student') }}</th>
              <th>{{ __('Date') }}</th>
              <th>{{ __('Class') }}</th>
              <th>{{ __('Teacher') }}</th>
              <th>{{ __('Attendance') }}</th>
              <th>{{ __('Last updated') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($rows as $r)
              @php $m = $r['marked']->first(); $st = $r['class']->student; @endphp
              <tr>
                <td>@if ($st)<span class="tb-att-name">{{ $st->name }}</span>@if ($st->c_name)<span class="tb-att-sub">{{ $st->c_name }}</span>@endif @else — @endif</td>
                <td class="text-sm text-nowrap" data-order="{{ $r['date']->format('Y-m-d') }}{{ $r['class']->start_time }}">{{ $r['date']->format('d M') }} <span class="text-xs text-secondary">{{ __($r['date']->format('D')) }}</span><br><span class="text-xs text-secondary">{{ $r['class']->timeRange() }}</span></td>
                <td class="text-sm">{{ \App\Support\ClassSessions::title($r['class']) }}</td>
                <td class="text-sm">{{ $r['class']->teacher?->name ?? '-' }}</td>
                <td class="text-sm" data-order="{{ $r['marked']->isEmpty() ? 0 : 1 }}">
                  @include('attendance._quick', ['class' => $r['class'], 'date' => $r['date'], 'mark' => $m, 'back' => request()->fullUrl()])
                </td>
                <td class="text-xs text-secondary text-nowrap" data-order="{{ $m?->updated_at?->format('YmdHi') }}">@if ($m){{ $m->updated_at?->format('d M H:i') }}<span class="d-block">{{ $m->markedBy?->name }}</span>@else — @endif</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-12">
    <div class="card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Students') }} <span class="text-secondary fw-normal">· {{ __('attendance rate') }}</span></h2></div>
      <div class="card-body table-responsive">
        <table class="table align-middle tb-list mb-0" id="att-students">
          <thead>
            <tr>
              <th>{{ __('Student') }}</th>
              <th class="text-center">{{ __('Attended') }}</th>
              <th class="text-center">{{ __('Absent') }}</th>
              <th class="text-center">{{ __('On leave') }}</th>
              <th class="text-end">{{ __('Rate') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($students as $s)
              @php $came = ($s['counts']['present'] ?? 0) + ($s['counts']['late'] ?? 0); @endphp
              <tr>
                <td class="text-sm">@if ($s['student'])<a href="{{ route('student.show', $s['student']) }}">{{ $s['student']->displayName() }}</a>@endif</td>
                <td class="text-sm text-center">{{ $came }}</td>
                <td class="text-sm text-center {{ ($s['counts']['absent'] ?? 0) ? 'text-danger font-weight-bold' : '' }}">{{ $s['counts']['absent'] ?? 0 }}</td>
                <td class="text-sm text-center">{{ $s['counts']['leave'] ?? 0 }}</td>
                <td class="text-sm text-end font-weight-bold {{ $s['rate'] !== null && $s['rate'] < 80 ? 'text-danger' : 'text-success' }}" data-order="{{ $s['rate'] ?? -1 }}">{{ $s['rate'] !== null ? $s['rate'].'%' : '-' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <p class="tb-help mt-3 mb-0">{{ __('Rate = attended ÷ classes marked (cancelled lessons not counted). Below 80% is shown in red.') }}</p>
      </div>
    </div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#att-sessions', 'options' => ['order' => [[1, 'desc']], 'pageLength' => 25, 'language' => ['emptyTable' => __('No classes in this month.')]]])
@include('layouts.partials.datatables', ['table' => '#att-students', 'options' => ['order' => [[4, 'asc']], 'pageLength' => 25, 'language' => ['emptyTable' => __('No attendance marked in this month.')]]])
@endsection
