{{-- One dated week of 1-to-1 lessons, always up to date. Expects $weekStart (Monday) and $weekRows; < > move a week. --}}
@php
  $prev = $weekStart->copy()->subWeek()->toDateString();
  $next = $weekStart->copy()->addWeek()->toDateString();
  $isThis = $weekStart->isSameDay(\App\Support\WeekTimetable::monday());
@endphp
<div class="card mt-4" id="week">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <h6 class="mb-0">{{ __('Week') }} <span class="text-sm text-secondary font-weight-normal">· {{ $weekStart->format('d M') }} – {{ $weekStart->copy()->addDays(6)->format('d M Y') }}@if ($isThis) · {{ __('this week') }}@endif</span></h6>
    <form method="GET" class="d-flex gap-1 align-items-center no-print">
      @foreach (request()->except('week') as $k => $v)@if (is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
      <a href="{{ request()->fullUrlWithQuery(['week' => $prev]) }}#week" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Previous week') }}">&lsaquo;</a>
      <input type="date" name="week" value="{{ $weekStart->toDateString() }}" class="form-control form-control-sm" style="width:9.5rem" onchange="this.form.submit()" aria-label="{{ __('Go to week of') }}">
      <a href="{{ request()->fullUrlWithQuery(['week' => $next]) }}#week" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Next week') }}">&rsaquo;</a>
      @unless ($isThis)<a href="{{ request()->fullUrlWithQuery(['week' => null]) }}#week" class="btn btn-sm btn-link mb-0">{{ __('This week') }}</a>@endunless
    </form>
  </div>
  <div class="card-body">
    @include('one_to_one._week_rows', ['rows' => $weekRows, 'showTeacher' => $showTeacher ?? true, 'showClashes' => $showClashes ?? false])
    <p class="text-xs text-secondary mt-2 mb-0">{{ __('Always up to date: changes to classes, make-ups, cover teachers and leave show here straight away.') }}</p>
  </div>
</div>
