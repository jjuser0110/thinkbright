{{-- All results of one student: exams from left (old) to right (new), one line per subject. Expects $student, $results (StudentResult::of). --}}
@php
  $marks = $results->mapWithKeys(fn ($r) => [$r->id => $r->bySubject()]);
  $names = $results->flatMap(fn ($r) => array_column($r->subjects, 'subject'))->unique()->values();
  $notes = $results->filter(fn ($r) => $r->note);
@endphp
@if ($results->isEmpty())
  <x-empty :message="__('No results yet.')" icon="results" class="py-3" />
@else
  <div class="table-responsive">
    <table class="table align-middle tb-list mb-0">
      <thead>
        <tr>
          <th>{{ __('Subject') }}</th>
          @foreach ($results as $r)
            <th class="text-nowrap">
              {{ $r->label() }}
                <a href="{{ route('student_result.edit', [$student, $r->id]) }}" class="text-secondary ms-1" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} {{ $r->label() }}"><i class="fa-solid fa-pencil"></i></a>
              @if ($r->exam)<span class="d-block text-xs text-secondary fw-normal" style="text-transform:none;letter-spacing:0">{{ $r->exam }}</span>@endif
            </th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @foreach ($names as $name)
          @php $before = null; @endphp
          <tr>
            <td class="font-weight-bold">{{ $name }}</td>
            @foreach ($results as $r)
              @php
                [$mark, $grade] = $marks[$r->id][$name] ?? [null, null];
                $change = $mark !== null && $before !== null ? round($mark - $before, 1) : 0;
                $before = $mark ?? $before;
              @endphp
              <td class="text-nowrap">
                @if ($mark === null && $grade === null)<span class="text-secondary">—</span>@else{{ $mark }} <strong>{{ $grade }}</strong>@endif
                {{-- Against the exam before. --}}
                @if ($change)<span class="text-xs {{ $change > 0 ? 'text-success' : 'text-danger' }}">{{ $change > 0 ? '▲' : '▼' }}{{ abs($change) }}</span>@endif
              </td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @if ($notes->isNotEmpty())
    <div class="px-3 pt-3 pb-2">
      @foreach ($notes as $r)<p class="text-sm mb-1"><span class="text-secondary">{{ $r->label() }}:</span> {{ $r->note }}</p>@endforeach
    </div>
  @endif
@endif
