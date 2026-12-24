{{-- tbOnLeave(teacher id, date, start, end): true when that teacher is on approved leave then. For the make-up forms. --}}
@php
  $teacherLeaves = \App\Models\LeaveApplication::allBranches()->where('status', 'approved')->whereIn('user_id', $teachers->pluck('id'))
    ->whereDate('end_date', '>=', today()->subDays(\App\Models\MakeupLesson::LOOK_BACK_DAYS))->get()
    ->map(fn ($l) => ['id' => $l->user_id, 'from' => $l->start_date->toDateString(), 'to' => $l->end_date->toDateString(), 'half' => $l->half])->values();
@endphp
@push('scripts')
<script>
  var tbLeaves = @json($teacherLeaves);
  function tbOnLeave(id, date, start, end) {
    return !! date && tbLeaves.some(function (l) {
      return l.id === +id && date >= l.from && date <= l.to
        && (l.half !== 'am' || start < @json(\App\Models\LeaveApplication::NOON_ENDS)) && (l.half !== 'pm' || end > @json(\App\Models\LeaveApplication::NOON_ENDS));
    });
  }
</script>
@endpush
