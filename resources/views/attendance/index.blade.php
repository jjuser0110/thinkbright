@extends('layouts.app')

@section('title', __('Attendance'))

@php
  $statusColor = \App\Models\ClassAttendance::COLORS;
@endphp

@section('body')
<div class="card mb-4">
  <div class="card-body py-3">
    <form method="GET" class="row g-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label" for="month">{{ __('Month') }}</label>
        <input type="month" class="form-control" id="month" name="month" value="{{ $month->format('Y-m') }}">
      </div>
      <div class="col-md-3">
        <label class="form-label" for="teacher_id">{{ __('Teacher') }}</label>
        <select class="form-select" id="teacher_id" name="teacher_id">
          <option value="">{{ __('All teachers') }}</option>
          @foreach ($teachers as $t)
            <option value="{{ $t->id }}" @selected($teacherId == $t->id)>{{ $t->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="show">{{ __('Show') }}</label>
        <select class="form-select" id="show" name="show">
          <option value="all" @selected($show === 'all')>{{ __('All classes') }}</option>
          <option value="not_marked" @selected($show === 'not_marked')>{{ __('Not marked only') }}</option>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn bg-gradient-primary mb-0 w-100">{{ __('Show') }}</button>
      </div>
    </form>
  </div>
</div>

<div class="row g-4">
  <div class="col-xl-7">
    <div class="card">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="mb-0">{{ __('Classes') }} <span class="text-secondary text-sm font-weight-normal">· {{ __($month->format('F')) }} {{ $month->format('Y') }}</span></h6>
        @if ($notMarked)
          <span class="badge bg-gradient-warning">{{ __(':count not marked', ['count' => $notMarked]) }}</span>
        @endif
      </div>
      <div class="card-body table-responsive">
        <table class="table align-middle mb-0" id="att-sessions">
          <thead>
            <tr>
              <th>{{ __('Date') }}</th>
              <th>{{ __('Class') }}</th>
              <th>{{ __('Teacher') }}</th>
              <th>{{ __('Attendance') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($rows as $r)
              @php $url = route('attendance.take', [\App\Support\ClassSessions::typeOf($r['class']), $r['class']->id, $r['date']->format('Y-m-d')]).'?back='.urlencode(request()->fullUrl()); @endphp
              <tr>
                <td class="text-sm text-nowrap" data-order="{{ $r['date']->format('Y-m-d') }}{{ $r['class']->start_time }}">{{ $r['date']->format('d M') }} <span class="text-xs text-secondary">{{ __($r['date']->format('D')) }}</span><br><span class="text-xs text-secondary">{{ $r['class']->timeRange() }}</span></td>
                <td class="text-sm">{{ \App\Support\ClassSessions::title($r['class']) }}</td>
                <td class="text-sm">{{ $r['class']->teacher?->name ?? '-' }}</td>
                <td class="text-sm text-nowrap">
                  @if ($r['marked']->isEmpty())
                    <a href="{{ $url }}" class="btn btn-sm btn-outline-warning mb-0">{{ __('Not marked') }}</a>
                  @else
                    <a href="{{ $url }}" class="text-body">
                      @foreach (\App\Models\ClassAttendance::STATUSES as $value => $label)
                        @if ($r['counts'][$value] ?? 0)
                          <span class="badge bg-gradient-{{ $statusColor[$value] }} me-1" title="{{ __($label) }}">{{ __($label) }} {{ $r['counts'][$value] }}</span>
                        @endif
                      @endforeach
                    </a>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-xl-5">
    <div class="card">
      <div class="card-header pb-0"><h6 class="mb-0">{{ __('Students') }} <span class="text-secondary text-sm font-weight-normal">· {{ __('attendance rate') }}</span></h6></div>
      <div class="card-body table-responsive">
        <table class="table align-middle mb-0" id="att-students">
          <thead>
            <tr>
              <th>{{ __('Student') }}</th>
              <th class="text-center" title="{{ __('Present') }} / {{ __('Late') }}">{{ __('Came') }}</th>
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
                <td class="text-sm text-center">{{ $came }}@if ($s['counts']['late'] ?? 0)<span class="text-xs text-secondary"> ({{ __(':count late', ['count' => $s['counts']['late']]) }})</span>@endif</td>
                <td class="text-sm text-center {{ ($s['counts']['absent'] ?? 0) ? 'text-danger font-weight-bold' : '' }}">{{ $s['counts']['absent'] ?? 0 }}</td>
                <td class="text-sm text-center">{{ $s['counts']['leave'] ?? 0 }}</td>
                <td class="text-sm text-end font-weight-bold {{ $s['rate'] !== null && $s['rate'] < 80 ? 'text-danger' : 'text-success' }}" data-order="{{ $s['rate'] ?? -1 }}">{{ $s['rate'] !== null ? $s['rate'].'%' : '-' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <p class="text-xs text-secondary mt-3 mb-0">{{ __('Rate = (present + late) ÷ classes marked (cancelled lessons not counted). Below 80% is shown in red.') }}</p>
      </div>
    </div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#att-sessions', 'options' => ['order' => [[0, 'desc']], 'pageLength' => 25, 'language' => ['emptyTable' => __('No classes in this month.')]]])
@include('layouts.partials.datatables', ['table' => '#att-students', 'options' => ['order' => [[4, 'asc']], 'pageLength' => 25, 'language' => ['emptyTable' => __('No attendance marked in this month.')]]])
@endsection
