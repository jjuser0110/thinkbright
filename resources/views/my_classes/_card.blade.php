{{--
  One "My ... classes" card. The 1-to-1 and the secondary card use this same partial so they look the same:
  header = title on the left, commission this month on the right; columns = Day & time, Subject, Student(s), Commission.
  Params: $title, $id, $rows (each: dayName, time, subject, sub, students [Student], commission, per), $lessons, $missed, $empty, $icon.
--}}
<div class="card mb-4" id="{{ $id }}">
  <div class="card-header pb-0 d-flex justify-content-between align-items-start">
    <h6 class="tb-card-title">{{ $title }}</h6>
    <div class="text-end">
      <p class="text-xs text-secondary mb-0">{{ __('Commission this month') }}</p>
      <h6 class="mb-0">RM {{ number_format($lessons->sum('commission'), 2) }}</h6>
      <p class="text-xs text-secondary mb-0">{{ __(':count lesson(s) taught', ['count' => $lessons->count()]) }}</p>
      @if ($missed->isNotEmpty())
        <p class="text-xs text-danger mb-0" title="{{ $missed->map(fn ($l) => $l['date'].' '.($l['class']->student?->name ?? $l['class']->subject))->implode(', ') }}">{{ __(':count lesson(s) not completed: RM:amount not earned', ['count' => $missed->count(), 'amount' => number_format($missed->sum('commission'), 2)]) }}</p>
      @endif
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <colgroup><col style="width:18%"><col style="width:22%"><col><col style="width:20%"></colgroup>
        <thead>
          <tr>
            <th>{{ __('Day & time') }}</th>
            <th>{{ __('Subject') }}</th>
            <th>{{ __('Student') }}</th>
            <th class="text-end">{{ __('Commission') }}</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($rows as $r)
            <tr>
              <td class="text-sm text-nowrap">{{ $r['day'] }}<br><span class="text-secondary">{{ $r['time'] }}</span></td>
              <td class="text-sm">{{ $r['subject'] }}<br><span class="text-xs text-secondary">{{ $r['sub'] }}</span></td>
              <td class="text-sm">
                @forelse ($r['students'] as $st)
                  {{-- One line per student: name, school, link to results. --}}
                  <div class="@if (! $loop->last) mb-1 @endif">{{ $st->displayName() }}@if ($st->school)<span class="text-xs text-secondary"> · {{ $st->school->name }}</span>@endif
                    @if (\App\Models\StudentResult::ready())<a href="{{ route('student_result.show', $st) }}" class="text-xs ms-1 text-nowrap" title="{{ __('Student results') }}"><i class="fa-solid fa-square-poll-vertical me-1"></i>{{ __('Results') }}</a>@endif</div>
                @empty
                  <span class="text-secondary">—</span>
                @endforelse
              </td>
              <td class="text-sm text-end text-nowrap">RM {{ number_format($r['commission'], 2) }}<br><span class="text-xs text-secondary">{{ $r['per'] }}</span></td>
            </tr>
          @empty
            <tr><td colspan="4"><x-empty :message="$empty" :icon="$icon" /></td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>
