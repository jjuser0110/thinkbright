{{--
  Secondary (group) classes inside Add / Edit Student, the same way as 1-to-1: "Add secondary class" adds a row.
  In a row, "Pick on calendar" shows every open class of the week: click one to join it (a full class shows Full and cannot be picked),
  or "New class" on a day to start a new class with this student. Expects $s (student or null), $teachers.
--}}
@php
  $mine = $s ? $s->secondaryEnrolments()->allBranches()->with('secondaryClass.teacher')
      ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', today()))->get()->filter(fn ($e) => $e->secondaryClass) : collect();
  $open = ($s ? \App\Models\SecondaryClass::ofBranch((int) $s->branch_id) : \App\Models\SecondaryClass::query())->with('teacher')->running()
      ->orderBy('day')->orderBy('start_time')->get()
      ->each(fn ($c) => $c->taken = $c->taken());
  // The student's level (saved, or just picked on the form): classes of that Form come first; another Form gets a yellow note.
  $lvl = (int) old('level', $s->level ?? 0);
  $fit = $lvl >= 7 && $lvl <= 12 ? 'form'.($lvl - 6) : null;
  $lvlName = \App\Models\Student::LEVELS[$lvl] ?? null;
  if ($fit) {
      $open = $open->sortBy(fn ($c) => [$c->level === $fit ? 0 : 1, $c->day, $c->start_time])->values();
  }
  // Classes the student is in already: shown on the calendar too, as "In this class" (not pickable again).
  $inIds = $mine->pluck('secondary_class_id')->all();
  // Times the student already has (1-to-1 or another secondary class): Busy on the calendar.
  $busy = $s ? $open->reject(fn ($c) => in_array($c->id, $inIds))->mapWithKeys(fn ($c) => [$c->id => $c->clashesForStudent($s->id)])->filter()->all() : [];
  $calDays = collect(\App\Models\OneToOneClass::DAYS)->filter(fn ($d, $n) => $n <= 6 || $open->contains('day', $n));
  $secRows = old('new_secondary', []);
  $stopSec = array_map('intval', old('secondary_stop', []));
  $defaultSecondaryFee = \App\Models\SecondaryClass::latest('id')->value('monthly_fee');
  $classData = $open->map(fn ($c) => ['id' => $c->id, 'level' => $c->level, 'subject' => $c->subject, 'teacher_id' => $c->teacher_id, 'day' => $c->day,
      'start' => substr($c->start_time, 0, 5), 'end' => substr($c->end_time, 0, 5), 'fee' => (float) $c->monthly_fee, 'commission' => (float) $c->commission_percent,
      'label' => $c->label().($c->teacher ? ' · '.$c->teacher->name : ''), 'seats' => $c->taken.'/'.$c->capacity])->keyBy('id');
@endphp
<div class="card mt-4" id="secondary">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div>
      <h6 class="tb-card-title">{{ __('Secondary classes') }}</h6>
      <p class="tb-help mb-0">{{ __('Group classes for secondary school, 2 hours a week. Pick a class on the calendar to join it (a full class cannot be picked), or start a new class.') }}</p>
    </div>
    <button type="button" class="btn btn-sm btn-outline-primary mb-0" data-sec-add><i class="fa-solid fa-plus me-1"></i>{{ __('Add secondary class') }}</button>
  </div>
  <div class="card-body">
    @error('secondary_join')<div class="alert alert-danger text-white text-sm py-2">{{ $message }}</div>@enderror
    @if ($mine->isNotEmpty())
      <div class="table-responsive mb-3">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ __('Subject') }}</th><th>{{ __('Teacher') }}</th><th>{{ __('Day & time') }}</th><th class="text-center">{{ __('Students') }}</th><th class="text-end">{{ __('Fee / month') }}</th><th class="text-end">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @foreach ($mine as $e)
              @php $c = $e->secondaryClass; @endphp
              <tr>
                <td class="text-sm">{{ $c->subject }} <span class="text-xs text-secondary">· {{ $c->levelName() }}</span></td>
                <td class="text-sm">{{ $c->teacher?->name }}</td>
                <td class="text-sm">{{ $c->dayName() }} {{ $c->timeRange() }}</td>
                <td class="text-sm text-center">{{ $c->taken() }}/{{ $c->capacity }}</td>
                <td class="text-sm text-end">{{ number_format($c->monthly_fee, 2) }}</td>
                <td class="text-sm text-end text-nowrap">
                  @if (auth()->user()->isAdmin())<x-actions class="me-2"><a href="{{ route('secondary.show', $c) }}" title="{{ __('Students') }}" aria-label="{{ __('Students') }}"><i class="fa-solid fa-users"></i></a></x-actions>@endif
                  <label class="mb-0"><input type="checkbox" name="secondary_stop[]" value="{{ $e->id }}" data-secondary-fee="{{ (float) $c->monthly_fee }}" data-mode="keep" @checked(in_array($e->id, $stopSec, true))> {{ __('Stop from today') }}</label>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif

    <div data-sec-rows>
      @foreach ($secRows as $i => $row)
        @include('student._secondary_row', ['i' => $i, 'row' => $row])
      @endforeach
    </div>
    @if ($mine->isEmpty() && ! $secRows)
      <p class="tb-empty py-3 mb-0" data-sec-empty>{{ __('No secondary classes. Press "Add secondary class" to add one.') }}</p>
    @endif
    <template data-sec-template>@include('student._secondary_row', ['i' => '__i__', 'row' => []])</template>
  </div>
</div>

<style>
  .tb-sec-cal td { vertical-align: top; min-width: 9rem; }
  .tb-sec-slot { display:block; width:100%; text-align:left; border:1px solid #DCFCE7; background:#F0FDF4; color:#065F46; border-radius:.5rem; padding:.35rem .5rem; margin-bottom:.4rem; font-size:.75rem; }
  .tb-sec-slot:hover:not(:disabled) { outline:2px solid #86EFAC; }
  .tb-sec-slot.is-chosen { background:#7c3aed; border-color:#7c3aed; color:#fff; }
  .tb-sec-slot.is-full { background:#FFE4E6; border-color:#FECDD3; color:#9F1239; cursor:not-allowed; }
  .tb-sec-slot.is-in { background:#EDE9FE; border-color:#C4B5FD; color:#5B21B6; cursor:not-allowed; }
  .tb-sec-slot.is-busy { background:#FEF3C7; border-color:#FDE68A; color:#92400E; }
  .tb-sec-new { display:block; width:100%; border:1px dashed #c4b5fd; background:#fff; color:#7c3aed; border-radius:.5rem; padding:.3rem; font-size:.75rem; }
</style>
<div class="modal fade" id="secCalendar" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title">{{ __('Pick secondary classes') }}</h6>
        <button type="button" class="btn-close text-dark" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">&times;</button>
      </div>
      <div class="modal-body pt-0">
        <p class="text-xs text-secondary mb-2">
          <span class="tb-cal-key" style="background:#F0FDF4">&nbsp;</span>{{ __('Seats left') }}
          <span class="tb-cal-key ms-3" style="background:#7c3aed">&nbsp;</span>{{ __('Chosen') }}
          <span class="tb-cal-key ms-3" style="background:#FFE4E6">&nbsp;</span>{{ __('Full') }}
          <span class="tb-cal-key ms-3" style="background:#FEF3C7">&nbsp;</span>{{ __('Student busy') }}
          · {{ __('Click a class to join it, or "New class" to start one on that day. Many classes can run at the same time.') }}
        </p>
        <div class="table-responsive">
          <table class="table table-sm table-bordered mb-0 tb-sec-cal">
            <thead><tr>@foreach ($calDays as $n => $d)<th class="text-center tb-cal-head">{{ __($d) }}</th>@endforeach</tr></thead>
            <tbody><tr>
              @foreach ($calDays as $n => $d)
                <td>
                  @foreach ($open->where('day', $n) as $c)
                    @php $in = in_array($c->id, $inIds); $full = $c->taken >= $c->capacity; $clash = $busy[$c->id] ?? null; @endphp
                    <button type="button" class="tb-sec-slot {{ $in ? 'is-in' : ($full ? 'is-full' : ($clash ? 'is-busy' : '')) }}" data-sec-pick="{{ $c->id }}"
                      @disabled($full || $in) @if ($clash) title="{{ implode('; ', $clash) }}" @endif>
                      <strong>{{ $c->timeRange() }}</strong><br>{{ $c->subject }} · {{ $c->levelName() }}
                      @if ($c->teacher)<br>{{ $c->teacher->name }}@endif
                      <br>@if ($in)<span class="badge bg-gradient-primary me-1">{{ __('In this class') }}</span>@endif
                      @if ($full)<span class="badge bg-gradient-danger me-1">{{ __('Full') }}</span>@endif<i class="fa-solid fa-users me-1"></i>{{ $c->taken }}/{{ $c->capacity }} · RM {{ number_format($c->monthly_fee, 2) }}
                      @if ($clash && ! $full)<br><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('Student busy') }}@endif
                      @if ($lvlName && $c->level !== $fit && ! $in)<br><span class="badge bg-warning text-dark mt-1"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('Student is :level', ['level' => __($lvlName)]) }}</span>@endif
                    </button>
                  @endforeach
                  <button type="button" class="tb-sec-new" data-sec-newday="{{ $n }}"><i class="fa-solid fa-plus me-1"></i>{{ __('New class') }}</button>
                </td>
              @endforeach
            </tr></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-sm bg-gradient-primary mb-0" data-bs-dismiss="modal">{{ __('Close') }}</button></div>
    </div>
  </div>
</div>

@push('scripts')
<script>
  (function () {
    var classes = @json($classData);
    var card = document.getElementById('secondary');
    var box = card.querySelector('[data-sec-rows]');
    var modal = document.getElementById('secCalendar');
    var current = null, next = box.querySelectorAll('[data-sec-row]').length + 100;
    var joinText = @json(__('Join')), newText = @json(__('New class')), seatsText = @json(__('students'));
    function f(row, name) { return row.querySelector('[data-f="' + name + '"]'); }
    // Day: tick boxes like the 1-to-1 days, but a secondary class has one day, so ticking one unticks the others.
    function dayOf(row) { var r = row.querySelector('[data-f="day"]:checked'); return r ? r.value : ''; }
    function setDay(row, d) { row.querySelectorAll('[data-f="day"]').forEach(function (r) { r.checked = +r.value === +d; }); }
    var lessons = {{ \App\Models\Setting::oneToOneLessons() }}, dayNames = @json(collect(\App\Models\OneToOneClass::DAYS)->map(fn ($n) => __($n)));
    var t = { month: @json(__('RM :amount a month')), teacher: @json(__('teacher gets RM :amount per student per lesson')) };
    function end(t) { if (!t) return ''; var p = t.split(':'), h = (+p[0] + 2) % 24; return (h < 10 ? '0' : '') + h + ':' + p[1]; }
    // A row joining a class: its fields are the class's (read only). A new class: the fields are typed.
    function paint(row) {
      var id = row.querySelector('[data-sec-class]').value, c = classes[id];
      row.querySelectorAll('[data-f]').forEach(function (el) {
        if (el.type === 'checkbox') { el.disabled = !!c && !el.checked; return; }
        el.readOnly = !!c; if (el.tagName === 'SELECT') el.style.pointerEvents = c ? 'none' : ''; el.classList.toggle('bg-light', !!c);
      });
      var fee = parseFloat(f(row, 'monthly_fee').value) || 0, pct = parseFloat(f(row, 'commission_percent').value) || 0;
      if (document.activeElement !== f(row, 'per_lesson')) f(row, 'per_lesson').value = fee ? (fee / lessons).toFixed(2) : '';
      row.querySelector('[data-sec-preview]').innerHTML = '<strong>' + t.month.replace(':amount', fee.toFixed(2)) + '</strong><br>' + t.teacher.replace(':amount', (fee / lessons * pct / 100).toFixed(2));
      row.querySelector('[data-sec-label]').innerHTML = c
        ? '<span class="badge bg-gradient-success me-1">' + joinText + '</span>' + c.label + ' · ' + c.seats + ' ' + seatsText
        : '<span class="badge bg-gradient-primary me-1">' + newText + '</span>' + [f(row, 'subject').value.trim(), dayOf(row) ? dayNames[dayOf(row)] : '', f(row, 'start_time').value ? f(row, 'start_time').value + ' – ' + end(f(row, 'start_time').value) : ''].filter(Boolean).join(' · ');
      document.dispatchEvent(new Event('tb-fees'));
    }
    function fill(row, c) {
      row.querySelector('[data-sec-class]').value = c ? c.id : '';
      row.querySelectorAll('[data-f="day"]').forEach(function (r) { r.disabled = false; });
      if (c) {
        f(row, 'level').value = c.level; f(row, 'subject').value = c.subject; f(row, 'teacher_id').value = c.teacher_id || '';
        setDay(row, c.day); f(row, 'start_time').value = c.start; f(row, 'monthly_fee').value = c.fee; f(row, 'commission_percent').value = c.commission;
      }
      paint(row);
    }
    // The other rows' times: a class at the same time cannot be picked too.
    function draw() {
      var taken = [];
      box.querySelectorAll('[data-sec-row]').forEach(function (r) { if (r !== current) taken.push({ id: r.querySelector('[data-sec-class]').value, day: dayOf(r), start: f(r, 'start_time').value }); });
      modal.querySelectorAll('[data-sec-pick]').forEach(function (btn) {
        if (btn.classList.contains('is-full') || btn.classList.contains('is-in')) return;
        var c = classes[btn.dataset.secPick];
        var clash = taken.some(function (t) { return t.id == c.id || (t.start && +t.day === +c.day && t.start < c.end && c.start < end(t.start)); });
        btn.disabled = clash;
        btn.style.opacity = clash ? .45 : '';
        btn.classList.toggle('is-chosen', current && current.querySelector('[data-sec-class]').value == c.id);
      });
    }
    card.querySelector('[data-sec-add]').addEventListener('click', function () {
      var html = card.querySelector('[data-sec-template]').innerHTML.replace(/__i__/g, next++);
      box.insertAdjacentHTML('beforeend', html);
      var empty = card.querySelector('[data-sec-empty]'); if (empty) empty.remove();
      var row = box.lastElementChild; paint(row);
      current = row; draw(); bootstrap.Modal.getOrCreateInstance(modal).show();
    });
    box.addEventListener('click', function (e) {
      var row = e.target.closest('[data-sec-row]'); if (!row) return;
      if (e.target.closest('[data-sec-remove]')) { row.remove(); document.dispatchEvent(new Event('tb-fees')); return; }
      if (e.target.closest('[data-sec-pick-open]')) { current = row; draw(); bootstrap.Modal.getOrCreateInstance(modal).show(); }
    });
    box.addEventListener('input', function (e) {
      var row = e.target.closest('[data-sec-row]'); if (!row) return;
      if (e.target === f(row, 'per_lesson') && e.target.value !== '') f(row, 'monthly_fee').value = ((parseFloat(e.target.value) || 0) * lessons).toFixed(2);
      paint(row);
    });
    box.addEventListener('change', function (e) {
      var row = e.target.closest('[data-sec-row]'); if (!row) return;
      if (e.target.matches('[data-f="day"]') && e.target.checked) setDay(row, e.target.value);
      paint(row);
    });
    modal.addEventListener('click', function (e) {
      if (!current) return;
      var pick = e.target.closest('[data-sec-pick]'), nd = e.target.closest('[data-sec-newday]');
      if (pick && !pick.disabled) { fill(current, classes[pick.dataset.secPick]); bootstrap.Modal.getOrCreateInstance(modal).hide(); }
      if (nd) { fill(current, null); setDay(current, nd.dataset.secNewday); paint(current); bootstrap.Modal.getOrCreateInstance(modal).hide(); f(current, 'subject').focus(); }
    });
    box.querySelectorAll('[data-sec-row]').forEach(paint);
  })();
</script>
@endpush
