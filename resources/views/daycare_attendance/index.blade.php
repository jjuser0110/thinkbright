@extends('layouts.app')

@section('title', __('Daycare Attendance'))

@section('body')
<x-page-header :title="__('Daycare Attendance')" :subtitle="__($date->format('l')).', '.$date->format('d M Y')">
{{-- One row: previous day, date, next day, Today. Next and Today stay in place (greyed out) on today, so the row does not jump. --}}
<form method="GET" class="tb-date-nav">
  <a href="{{ route('daycare_attendance.index', ['date' => $date->copy()->subDay()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Previous day') }}" aria-label="{{ __('Previous day') }}"><i class="fa-solid fa-chevron-left"></i></a>
  <input type="date" name="date" class="form-control form-control-sm" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()" aria-label="{{ __('Date') }}">
  @if ($date->lt(today()))
    <a href="{{ route('daycare_attendance.index', ['date' => $date->copy()->addDay()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Next day') }}" aria-label="{{ __('Next day') }}"><i class="fa-solid fa-chevron-right"></i></a>
    <a href="{{ route('daycare_attendance.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Today') }}</a>
  @else
    <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true"><i class="fa-solid fa-chevron-right"></i></span>
    <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true">{{ __('Today') }}</span>
  @endif
</form>
</x-page-header>

<form method="POST" action="{{ route('daycare_attendance.save', $date->toDateString()) }}" id="att-form">
  @csrf
  {{-- Summary pills (same on 1-to-1 attendance). --}}
  <div class="tb-att-pills">
    <span class="tb-att-pill is-present"><i class="fa-solid fa-check"></i>{{ __('Attended') }} <strong><span data-count="present">{{ $counts['present'] ?? 0 }}</span>/{{ $students->count() }}</strong></span>
    <span class="tb-att-pill is-absent"><i class="fa-solid fa-xmark"></i>{{ __('Absent') }} <strong data-count="absent">{{ $counts['absent'] ?? 0 }}</strong></span>
    <span class="tb-att-pill is-leave"><i class="fa-solid fa-calendar-minus"></i>{{ __('On leave') }} <strong data-count="leave">{{ $counts['leave'] ?? 0 }}</strong></span>
    <span class="tb-att-pill"><i class="fa-solid fa-users"></i>{{ __('Total') }} <strong>{{ $students->count() }}</strong></span>
  </div>
  <div class="card">
    <div class="tb-card-head">
      <h2 class="tb-card-title">{{ __('Students') }} <span class="text-secondary fw-normal">· {{ __(':count students', ['count' => $students->count()]) }}</span></h2>
      @if ($students->isNotEmpty())
        <button type="button" class="btn btn-sm btn-outline-success mb-0" id="all-present"><i class="fa-solid fa-check-double me-1"></i>{{ __('Everyone else attended') }}</button>
      @endif
    </div>
    <div class="card-body p-0 table-responsive">
      <table class="table align-middle tb-list mb-0 tb-stack-sm">
        <thead>
          <tr>
            <th>{{ __('Student') }}</th>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('Status') }}</th>
            <th>{{ __('Note') }}</th>
            <th>{{ __('Last updated') }}</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($students as $s)
            @php $mark = $marks->get($s->id); $current = old('status.'.$s->id, $mark?->status); @endphp
            <tr>
              <td><span class="tb-att-name">{{ $s->name }}</span>@if ($s->c_name)<span class="tb-att-sub">{{ $s->c_name }}</span>@endif @unless ($s->bath_lunch)<span class="tb-att-sub">{{ __('no lunch') }}</span>@endunless</td>
              @allbranches<td class="text-sm">{{ $s->branch?->name }}</td>@endallbranches
              <td>@include('attendance._seg', ['statuses' => \App\Models\DaycareAttendance::STATUSES, 'sid' => $s->id, 'current' => $current, 'prefix' => 'd'])</td>
              <td><input type="text" class="form-control form-control-sm" name="note[{{ $s->id }}]" value="{{ old('note.'.$s->id, $mark?->note) }}" maxlength="255" placeholder="{{ __('optional') }}"></td>
              <td class="text-xs text-secondary text-nowrap">@if ($mark){{ $mark->updated_at?->format('d M H:i') }}<span class="d-block">{{ $mark->markedBy?->name }}</span>@else — @endif</td>
            </tr>
          @empty
            <tr><td colspan="5"><x-empty :message="__('No daycare students.')" icon="daycare" /></td></tr>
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
      @if ($students->isNotEmpty())
        <button type="submit" class="btn btn-primary mb-0">{{ __('Save attendance') }}</button>
      @endif
    </div>
  </div>
</form>

@push('scripts')
<script>
  (function () {
    var form = document.getElementById('att-form');
    function count() {
      ['present', 'absent', 'leave'].forEach(function (s) {
        var el = document.querySelector('[data-count="' + s + '"]');
        if (el) el.textContent = form.querySelectorAll('input.btn-check[value="' + s + '"]:checked').length;
      });
    }
    form.addEventListener('change', count);
    var btn = document.getElementById('all-present');
    if (btn) btn.addEventListener('click', function () {
      form.querySelectorAll('input.btn-check[value="present"]').forEach(function (r) {
        if (!form.querySelector('input.btn-check[name="' + r.name + '"]:checked')) r.checked = true;
      });
      count();
    });
    form.addEventListener('submit', function () {
      form.querySelectorAll('input[data-empty]').forEach(function (h) {
        h.disabled = !!form.querySelector('input.btn-check[name="' + h.name + '"]:checked');
      });
    });
  })();
</script>
@endpush
@endsection
