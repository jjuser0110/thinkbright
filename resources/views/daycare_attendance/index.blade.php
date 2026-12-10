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
  <div class="card">
    <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <div class="text-sm">
        <span class="badge bg-gradient-success me-1">{{ __('Attended') }} <span data-count="present">{{ $counts['present'] ?? 0 }}</span></span>
        <span class="badge bg-gradient-danger me-1">{{ __('Absent') }} <span data-count="absent">{{ $counts['absent'] ?? 0 }}</span></span>
        <span class="badge bg-gradient-secondary me-1">{{ __('On leave') }} <span data-count="leave">{{ $counts['leave'] ?? 0 }}</span></span>
        <span class="text-secondary">{{ __(':count students', ['count' => $students->count()]) }}</span>
      </div>
      @if ($students->isNotEmpty())
        <button type="button" class="btn btn-sm btn-outline-success mb-0" id="all-present"><i class="fa-solid fa-check-double me-1"></i>{{ __('Everyone else attended') }}</button>
      @endif
    </div>
    <div class="card-body table-responsive">
      <table class="table align-middle mb-0 tb-stack-sm">
        <thead>
          <tr>
            <th>{{ __('Student') }}</th>
            @allbranches<th>{{ __('Branch') }}</th>@endallbranches
            <th>{{ __('Status') }}</th>
            <th>{{ __('Note') }}</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($students as $s)
            @php $mark = $marks->get($s->id); $current = old('status.'.$s->id, $mark?->status); @endphp
            <tr>
              <td class="text-sm">{{ $s->displayName() }}@unless ($s->bath_lunch)<span class="text-xs text-secondary d-block">{{ __('no lunch') }}</span>@endunless</td>
              @allbranches<td class="text-sm">{{ $s->branch?->name }}</td>@endallbranches
              <td>
                <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="{{ __('Status') }}">
                  @foreach (\App\Models\DaycareAttendance::STATUSES as $value => $label)
                    @php $color = \App\Models\ClassAttendance::COLORS[$value]; @endphp
                    <input type="radio" class="btn-check" name="status[{{ $s->id }}]" id="d{{ $s->id }}{{ $value }}" value="{{ $value }}" @checked($current === $value)>
                    <label class="btn btn-outline-{{ $color }} mb-0" for="d{{ $s->id }}{{ $value }}">{{ __($label) }}</label>
                  @endforeach
                </div>
                <input type="hidden" name="status[{{ $s->id }}]" value="" disabled data-empty>
              </td>
              <td><input type="text" class="form-control form-control-sm" name="note[{{ $s->id }}]" value="{{ old('note.'.$s->id, $mark?->note) }}" maxlength="255" placeholder="{{ __('optional') }}"></td>
            </tr>
          @empty
            <tr><td colspan="4"><x-empty :message="__('No daycare students.')" icon="daycare" /></td></tr>
          @endforelse
        </tbody>
      </table>
      @if ($marks->isNotEmpty())
        @php $last = $marks->sortByDesc('updated_at')->first(); @endphp
        <p class="tb-help mt-3 mb-0">{{ __('Last saved by :name on :time.', ['name' => $last->markedBy?->name ?? '-', 'time' => $last->updated_at->format('d M Y H:i')]) }}</p>
      @endif
    </div>
  </div>
  @if ($students->isNotEmpty())
    <x-form-actions><button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save attendance') }}</button></x-form-actions>
  @endif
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
