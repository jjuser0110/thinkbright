@extends('layouts.app')

@section('title', __('Attendance'))

@section('body')
<x-page-header :title="\App\Support\ClassSessions::title($class)" :subtitle="__($date->format('l')).', '.$date->format('d M Y').' · '.$class->timeRange().($class->teacher ? ' · '.$class->teacher->name : '')" />
<form method="POST" action="{{ route('attendance.save', [$type, $class->id, $date->format('Y-m-d')]) }}">
  @csrf
  <input type="hidden" name="back" value="{{ $back }}">
  @php
    $takeCounts = $marks->countBy('status');
    $begun = \App\Support\ClassSessions::begun($date, $start);
    $off = $closed ? array_keys(\App\Models\ClassAttendance::STATUSES) : ($begun ? [] : ['present', 'absent']);
  @endphp
  {{-- Summary pills (same as daycare attendance). --}}
  <div class="tb-att-pills">
    <span class="tb-att-pill is-present"><i class="fa-solid fa-check"></i>{{ __('Attended') }} <strong>{{ $takeCounts['present'] ?? 0 }}/{{ $students->count() }}</strong></span>
    <span class="tb-att-pill is-absent"><i class="fa-solid fa-xmark"></i>{{ __('Absent') }} <strong>{{ $takeCounts['absent'] ?? 0 }}</strong></span>
    <span class="tb-att-pill is-leave"><i class="fa-solid fa-calendar-minus"></i>{{ __('On leave') }} <strong>{{ $takeCounts['leave'] ?? 0 }}</strong></span>
    <span class="tb-att-pill is-cancelled"><i class="fa-solid fa-ban"></i>{{ __('Cancelled') }} <strong>{{ $takeCounts['cancelled'] ?? 0 }}</strong></span>
    <span class="tb-att-pill"><i class="fa-solid fa-users"></i>{{ __('Total') }} <strong>{{ $students->count() }}</strong></span>
  </div>
  <div class="card">
    <div class="tb-card-head">
      <h2 class="tb-card-title">{{ __('Students') }}</h2>
      @include('attendance._lock_note')
      @if ($students->count() > 1 && ! $off)
        <button type="button" class="btn btn-sm btn-outline-success mb-0" id="all-present"><i class="fa-solid fa-check-double me-1"></i>{{ __('Everyone attended') }}</button>
      @endif
    </div>
    <div class="card-body p-0 table-responsive">
      <table class="table align-middle tb-list mb-0 tb-stack-sm">
        <thead>
          <tr>
            <th>{{ __('Student') }}</th>
            <th>{{ __('Status') }}</th>
            <th>{{ __('Note') }}</th>
            <th>{{ __('Last updated') }}</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($students as $s)
            @php $mark = $marks->get($s->id); $current = old('status.'.$s->id, $mark?->status); @endphp
            <tr>
              <td><span class="tb-att-name">{{ $s->name }}@if ($s->makeup_guest)<span class="badge bg-gradient-primary ms-1">{{ __('Make-up') }}</span>@endif</span>@if ($s->c_name)<span class="tb-att-sub">{{ $s->c_name }}</span>@endif</td>
              <td>@include('attendance._seg', ['statuses' => \App\Models\ClassAttendance::STATUSES, 'sid' => $s->id, 'current' => $current, 'prefix' => 'st', 'off' => $off])</td>
              <td><input type="text" class="form-control form-control-sm" name="note[{{ $s->id }}]" value="{{ old('note.'.$s->id, $mark?->note) }}" maxlength="255" placeholder="{{ __('optional') }}" @readonly($closed)></td>
              <td class="text-xs text-secondary text-nowrap">@if ($mark){{ $mark->updated_at?->format('d M H:i') }}<span class="d-block">{{ $mark->markedBy?->name }}</span>@else — @endif</td>
            </tr>
          @empty
            <tr><td colspan="4"><x-empty :message="__('No students in this class on this day.')" icon="students" /></td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    <div class="tb-att-foot">
      <span class="tb-help mb-0">
        @if ($marks->isNotEmpty())
          @php $last = $marks->sortByDesc('updated_at')->first(); @endphp
          {{ __('Last saved by :name on :time.', ['name' => $last->markedBy?->name ?? '-', 'time' => $last->updated_at->format('d M Y H:i')]) }}
        @endif
      </span>
      <div class="d-flex gap-2">
        <a href="{{ $back }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
        @if ($students->isNotEmpty() && ! $closed)<button type="submit" class="btn btn-primary mb-0">{{ __('Save attendance') }}</button>@endif
      </div>
    </div>
  </div>
</form>

@push('scripts')
<script>
  (function () {
    var btn = document.getElementById('all-present');
    if (btn) btn.addEventListener('click', function () {
      document.querySelectorAll('input.btn-check[value="present"]').forEach(function (r) {
        var group = document.querySelectorAll('input.btn-check[name="' + r.name + '"]:checked');
        if (!group.length) r.checked = true;
      });
    });
    // A student with no status chosen sends an empty value, so the "status" list is never missing.
    document.querySelector('form').addEventListener('submit', function () {
      document.querySelectorAll('input[data-empty]').forEach(function (h) {
        h.disabled = !!document.querySelector('input.btn-check[name="' + h.name + '"]:checked');
      });
    });
  })();
</script>
@endpush
@endsection
