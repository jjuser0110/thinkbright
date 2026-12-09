{{-- 1-to-1 classes inside Add / Edit Student. Expects $s (student or null), $teachers, $defaultOneToOneFee. --}}
@php
  $existing = $s ? $s->oneToOneClasses()->allBranches()->with('teacher')->where('is_active', true)
      ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->orderBy('day')->orderBy('start_time')->get() : collect();
  $rows = old('new_classes', []);
  $stop = array_map('intval', old('stop_classes', []));
@endphp
<div class="card mt-4" id="one-to-one">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div>
      <h6 class="mb-0">{{ __('1-to-1 classes') }}</h6>
      <p class="text-sm text-secondary mb-0">{{ __('Each lesson is 1h30. Fee and commission use the defaults unless you change them.') }}</p>
    </div>
    <button type="button" class="btn btn-sm btn-outline-primary mb-0" data-add-class><i class="fa-solid fa-plus me-1"></i>{{ __('Add 1-to-1 class') }}</button>
  </div>
  <div class="card-body">
    @if ($existing->isNotEmpty())
      <div class="table-responsive mb-3">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ __('Subject') }}</th><th>{{ __('Teacher') }}</th><th>{{ __('Day & time') }}</th><th class="text-end">{{ __('Fee / month') }}</th><th></th></tr></thead>
          <tbody>
            @foreach ($existing as $c)
              <tr>
                <td class="text-sm">{{ $c->subject }}</td>
                <td class="text-sm">{{ $c->teacher?->name }}</td>
                <td class="text-sm">{{ $c->dayName() }} {{ $c->timeRange() }}@if ($c->start_date?->gt(today()))<br><span class="text-xs text-info">{{ __('Starts :date', ['date' => $c->start_date->format('d M Y')]) }}</span>@endif</td>
                <td class="text-sm text-end">{{ number_format($c->monthly_fee, 2) }}</td>
                <td class="text-sm text-end text-nowrap">
                  <a href="{{ route('one_to_one.edit', [$c, 'back' => route('student.edit', $s).'#one-to-one']) }}" class="btn btn-link text-secondary p-0 mb-0 me-3" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} {{ $c->subject }}"><i class="fa-solid fa-pen-to-square"></i></a>
                  <label class="mb-0"><input type="checkbox" name="stop_classes[]" value="{{ $c->id }}" @checked(in_array($c->id, $stop, true))> {{ __('Stop from today') }}</label>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif

    <div data-class-rows>
      @foreach ($rows as $i => $row)
        @include('student._one_to_one_row', ['i' => $i, 'row' => $row])
      @endforeach
    </div>
    @if ($existing->isEmpty() && ! $rows)
      <p class="text-sm text-secondary mb-0" data-class-empty>{{ __('No 1-to-1 classes. Press "Add 1-to-1 class" to add one.') }}</p>
    @endif
    <template data-class-template>@include('student._one_to_one_row', ['i' => '__i__', 'row' => []])</template>
  </div>
</div>

@include('one_to_one._calendar')

@push('scripts')
<script>
  (function () {
    // Each class row: "Pick on calendar" shows once a teacher is chosen; a free cell fills that row's time and days.
    var studentId = @json($s?->id);
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-pick-calendar]');
      if (!btn) return;
      var row = btn.closest('[data-class-row]'), teacher = row.querySelector('[name$="[teacher_id]"]');
      var start = row.querySelector('[name$="[start_time]"]'), boxes = function () { return row.querySelectorAll('[name$="[days][]"]'); };
      tbCalendar.open({
        teacherId: teacher.value, teacherName: teacher.value ? teacher.options[teacher.selectedIndex].text : '', studentId: studentId,
        teachers: Array.prototype.filter.call(teacher.options, function (o) { return o.value; }).map(function (o) { return { id: +o.value, name: o.text }; }),
        setTeacher: function (id) { teacher.value = id; },
        from: row.querySelector('[name$="[start_date]"]').value,
        chosen: function () { return { time: start.value, days: Array.prototype.filter.call(boxes(), function (c) { return c.checked; }).map(function (c) { return +c.value; }) }; },
        pick: function (day, time) {
          if (start.value !== time) { boxes().forEach(function (c) { c.checked = false; }); start.value = time; }
          var box = row.querySelector('[name$="[days][]"][value="' + day + '"]');
          if (box) box.checked = !box.checked;
        },
      });
    });
  })();
</script>
@endpush
@push('scripts')
<script>
  (function () {
    var box = document.querySelector('[data-class-rows]');
    var tpl = document.querySelector('[data-class-template]');
    var next = {{ $rows ? max(array_keys($rows)) + 1 : 0 }};
    document.querySelectorAll('[data-add-class]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        box.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, next++));
        var empty = document.querySelector('[data-class-empty]');
        if (empty) empty.remove();
      });
    });
    box.addEventListener('click', function (e) {
      if (e.target.closest('[data-remove-class]')) e.target.closest('[data-class-row]').remove();
    });
  })();
</script>
@endpush
