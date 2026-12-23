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
      <h6 class="tb-card-title">{{ __('1-to-1 classes') }}</h6>
      <p class="tb-help mb-0">{{ __('Each lesson is 1h30. :n lessons a month per day chosen. Fee and commission are filled in; change them if this class is different.', ['n' => $oneToOneLessons]) }}</p>
    </div>
    <button type="button" class="btn btn-sm btn-outline-primary mb-0" data-add-class><i class="fa-solid fa-plus me-1"></i>{{ __('Add 1-to-1 class') }}</button>
  </div>
  <div class="card-body">
    @if ($existing->isNotEmpty())
      <div class="table-responsive mb-3">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ __('Subject') }}</th><th>{{ __('Teacher') }}</th><th>{{ __('Day & time') }}</th><th class="text-end">{{ __('Fee / month') }}</th><th class="text-end">{{ __('Commission') }}</th><th class="text-end">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @foreach ($existing as $c)
              <tr>
                <td class="text-sm">{{ $c->subject }}</td>
                <td class="text-sm">{{ $c->teacher?->name }}</td>
                <td class="text-sm">{{ $c->dayName() }} {{ $c->timeRange() }}@if ($c->start_date?->gt(today()))<br><span class="text-xs text-info">{{ __('Starts :date', ['date' => $c->start_date->format('d M Y')]) }}</span>@endif</td>
                <td class="text-sm text-end" data-existing-fee="{{ in_array($c->id, $stop, true) ? 0 : (float) $c->monthly_fee }}">{{ number_format($c->monthly_fee, 2) }}</td>
                <td class="text-sm text-end">{{ rtrim(rtrim(number_format((float) $c->commission_percent, 2), '0'), '.') }}% <span class="text-xs text-secondary">(RM {{ number_format((float) $c->monthly_fee * (float) $c->commission_percent / 100, 2) }})</span></td>
                <td class="text-sm text-end text-nowrap">
                  <x-actions class="me-2"><a href="{{ route('one_to_one.edit', [$c, 'back' => route('student.edit', $s).'#one-to-one']) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} {{ $c->subject }}"><i class="fas fa-pencil-alt"></i></a></x-actions>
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
      <p class="tb-empty py-3 mb-0" data-class-empty>{{ __('No 1-to-1 classes. Press "Add 1-to-1 class" to add one.') }}</p>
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
      if (e.target.closest('[data-remove-class]')) { e.target.closest('[data-class-row]').remove(); document.dispatchEvent(new Event('tb-fees')); }
    });
    // Per lesson <-> per month, and what this class adds up to (fee x days ticked, teacher's share).
    var lessons = {{ $oneToOneLessons }};
    var t = { days: @json(__(':n day(s) a week')), month: @json(__('RM :amount a month')), teacher: @json(__('teacher gets RM :amount')) };
    function preview(row) {
      var fee = row.querySelector('[data-month-fee]'), pct = row.querySelector('[data-commission]'), out = row.querySelector('[data-fee-preview]');
      var n = row.querySelectorAll('[name$="[days][]"]:checked').length, total = (parseFloat(fee.value) || 0) * n;
      out.innerHTML = '<strong>' + t.days.replace(':n', n) + ' × ' + lessons + '</strong><br>' + t.month.replace(':amount', total.toFixed(2))
        + ' · ' + t.teacher.replace(':amount', (total * (parseFloat(pct.value) || 0) / 100).toFixed(2));
      row.dataset.total = total;
      var sel = row.querySelector('[name$="[teacher_id]"]'), st = row.querySelector('[name$="[start_time]"]').value;
      var days = Array.prototype.filter.call(row.querySelectorAll('[name$="[days][]"]'), function (c) { return c.checked; }).map(function (c) { return c.parentNode.textContent.trim(); });
      row.querySelector('[data-class-label]').textContent = [row.querySelector('[name$="[subject]"]').value.trim(), sel.value ? sel.options[sel.selectedIndex].text.trim() : '',
        [days.join(', '), st ? st + ' – ' + tbCalendar.plus90(st) : ''].filter(Boolean).join(' ')].filter(Boolean).join(' · ');
    }
    function all() { box.querySelectorAll('[data-class-row]').forEach(preview); document.dispatchEvent(new Event('tb-fees')); }
    box.addEventListener('input', function (e) {
      var row = e.target.closest('[data-class-row]'); if (!row) return;
      if (e.target.matches('[data-per-lesson]')) row.querySelector('[data-month-fee]').value = ((parseFloat(e.target.value) || 0) * lessons).toFixed(2);
      if (e.target.matches('[data-month-fee]')) row.querySelector('[data-per-lesson]').value = e.target.value ? ((parseFloat(e.target.value) || 0) / lessons).toFixed(2) : '';
      all();
    });
    box.addEventListener('change', all);
    document.querySelectorAll('[name="stop_classes[]"]').forEach(function (c) { c.addEventListener('change', function () {
      var cell = c.closest('tr').querySelector('[data-existing-fee]'); cell.dataset.existingFee = c.checked ? 0 : cell.dataset.fee; document.dispatchEvent(new Event('tb-fees'));
    }); });
    document.querySelectorAll('[data-existing-fee]').forEach(function (c) { c.dataset.fee = c.textContent.replace(/,/g, ''); });
    document.querySelectorAll('[data-add-class]').forEach(function (b) { b.addEventListener('click', all); });
    all();
  })();
</script>
@endpush
