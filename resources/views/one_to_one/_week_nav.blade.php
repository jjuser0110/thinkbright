{{-- Week picker for a dated timetable: ‹ date › and "This week". Expects $weekStart (Monday). --}}
@php $isThis = $weekStart->isSameDay(\App\Support\WeekTimetable::monday()); @endphp
<form method="GET" class="d-flex gap-1 align-items-center no-print">
  @foreach (request()->except('week') as $k => $v)@if (is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
  <a href="{{ request()->fullUrlWithQuery(['week' => $weekStart->copy()->subWeek()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Previous week') }}">&lsaquo;</a>
  <input type="date" name="week" value="{{ $weekStart->toDateString() }}" class="form-control form-control-sm" style="width:9.5rem" onchange="this.form.submit()" aria-label="{{ __('Go to week of') }}">
  <a href="{{ request()->fullUrlWithQuery(['week' => $weekStart->copy()->addWeek()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary mb-0" aria-label="{{ __('Next week') }}">&rsaquo;</a>
  @unless ($isThis)<a href="{{ request()->fullUrlWithQuery(['week' => null]) }}" class="btn btn-sm btn-link mb-0">{{ __('This week') }}</a>@endunless
</form>
