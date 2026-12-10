@extends('layouts.app')

@section('title', __('Attendance'))

@section('body')
<x-page-header :title="\App\Support\ClassSessions::title($class)" :subtitle="__($date->format('l')).', '.$date->format('d M Y').' · '.$class->timeRange().($class->teacher ? ' · '.$class->teacher->name : '')" :back="$back" />
<form method="POST" action="{{ route('attendance.save', [$type, $class->id, $date->format('Y-m-d')]) }}">
  @csrf
  <input type="hidden" name="back" value="{{ $back }}">
  <div class="card">
    <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h6 class="tb-card-title">{{ __('Students') }}</h6>
      @if ($students->count() > 1)
        <button type="button" class="btn btn-sm btn-outline-success mb-0" id="all-present"><i class="fa-solid fa-check-double me-1"></i>{{ __('Everyone attended') }}</button>
      @endif
    </div>
    <div class="card-body table-responsive">
      <table class="table align-middle mb-0 tb-stack-sm">
        <thead>
          <tr>
            <th>{{ __('Student') }}</th>
            <th>{{ __('Status') }}</th>
            <th>{{ __('Note') }}</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($students as $s)
            @php $mark = $marks->get($s->id); $current = old('status.'.$s->id, $mark?->status); @endphp
            <tr>
              <td class="text-sm">{{ $s->displayName() }}</td>
              <td>
                <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="{{ __('Status') }}">
                  @foreach (\App\Models\ClassAttendance::STATUSES as $value => $label)
                    @php $color = \App\Models\ClassAttendance::COLORS[$value]; @endphp
                    <input type="radio" class="btn-check" name="status[{{ $s->id }}]" id="st{{ $s->id }}{{ $value }}" value="{{ $value }}" @checked($current === $value)>
                    <label class="btn btn-outline-{{ $color }} mb-0" for="st{{ $s->id }}{{ $value }}">{{ __($label) }}</label>
                  @endforeach
                </div>
                <input type="hidden" name="status[{{ $s->id }}]" value="" disabled data-empty>
              </td>
              <td><input type="text" class="form-control form-control-sm" name="note[{{ $s->id }}]" value="{{ old('note.'.$s->id, $mark?->note) }}" maxlength="255" placeholder="{{ __('optional') }}"></td>
            </tr>
          @empty
            <tr><td colspan="3"><x-empty :message="__('No students in this class on this day.')" icon="students" /></td></tr>
          @endforelse
        </tbody>
      </table>
      @if ($marks->isNotEmpty())
        @php $last = $marks->sortByDesc('updated_at')->first(); @endphp
        <p class="tb-help mt-3 mb-0">{{ __('Last saved by :name on :time.', ['name' => $last->markedBy?->name ?? '-', 'time' => $last->updated_at->format('d M Y H:i')]) }}</p>
      @endif
    </div>
  </div>

  <x-form-actions>
    <a href="{{ $back }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
    @if ($students->isNotEmpty())<button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Save attendance') }}</button>@endif
  </x-form-actions>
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
