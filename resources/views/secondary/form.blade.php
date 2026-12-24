@extends('layouts.app')

@php $editing = $class->exists; @endphp
@section('title', $editing ? __('Edit secondary class') : __('Add secondary class'))

@section('body')
{{-- Same layout as Add 1-to-1 class: class card, fee & commission card, summary with Save on the right. --}}
<x-page-header :title="$editing ? __('Edit secondary class') : __('Add secondary class')" />
<form method="POST" action="{{ $editing ? route('secondary.update', $class) : route('secondary.store') }}">
  @csrf
  @if ($editing) @method('PUT') @endif
  <div class="row g-4 tb-form-layout">
    <div class="col-lg-8">
      <div class="card mb-4">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-people-group"></i>{{ __('Class') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            @include('branch._field', ['record' => $class, 'class' => 'col-md-12'])
            <div class="col-md-6">
              <label class="form-label tb-required" for="level">{{ __('Form') }}</label>
              <select class="form-select" id="level" name="level" required>
                @foreach (\App\Models\SecondaryClass::LEVELS as $key => [$name, $seats])
                  <option value="{{ $key }}" data-seats="{{ $seats }}" @selected(old('level', $class->level) === $key)>{{ $name }} · {{ __(':n seats', ['n' => $seats]) }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label tb-required" for="teacher_id">{{ __('Teacher') }}</label>
              <select class="form-select tb-select2" id="teacher_id" name="teacher_id" required>
                <option value="">{{ __('-- Select Teacher --') }}</option>
                @foreach ($teachers as $t)
                  <option value="{{ $t->id }}" @selected((int) old('teacher_id', $class->teacher_id) === $t->id)>{{ $t->name }}</option>
                @endforeach
              </select>
              @error('teacher_id')<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-12">
              <label class="form-label tb-required" for="subject">{{ __('Subject') }}</label>
              <input type="text" class="form-control @error('subject') is-invalid @enderror" id="subject" name="subject" value="{{ old('subject', $class->subject) }}" maxlength="100" placeholder="{{ __('e.g. Maths') }}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="day">{{ __('Day') }}</label>
              <select class="form-select" id="day" name="day" required>
                @foreach (\App\Models\OneToOneClass::DAYS as $n => $name)
                  <option value="{{ $n }}" @selected((int) old('day', $class->day ?? (now()->dayOfWeekIso <= 5 ? now()->dayOfWeekIso : 1)) === $n)>{{ __($name) }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="start_time">{{ __('Start') }}</label>
              <input type="time" class="form-control @error('start_time') is-invalid @enderror" id="start_time" name="start_time" value="{{ old('start_time', $class->start_time ? substr($class->start_time, 0, 5) : '') }}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="end_time">{{ __('End') }} <span class="text-secondary font-weight-normal">· 2h</span></label>
              <input type="time" class="form-control bg-gray-100" id="end_time" value="{{ $class->end_time ? substr($class->end_time, 0, 5) : '' }}" readonly tabindex="-1">
            </div>
            @error('start_time')<div class="col-12 text-danger text-xs mt-0">{{ $message }}</div>@enderror
            <div class="col-12">
              <button type="button" class="btn btn-sm btn-outline-primary mb-0" data-pick-calendar><i class="fa-regular fa-calendar me-1"></i>{{ __('Pick on calendar') }}</button>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="capacity">{{ __('Seats') }}</label>
              <input type="number" class="form-control" id="capacity" name="capacity" min="1" max="50" value="{{ old('capacity', $class->capacity) }}" required>
              @error('capacity')<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="start_date">{{ __('Start date') }}</label>
              <input type="date" class="form-control" id="start_date" name="start_date" value="{{ old('start_date', $class->start_date?->format('Y-m-d')) }}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="end_date">{{ __('End date') }}</label>
              <input type="date" class="form-control" id="end_date" name="end_date" value="{{ old('end_date', $class->end_date?->format('Y-m-d')) }}">
            </div>
            @unless ($editing)
              {{-- New class: its first students (more can be added later on the class page or the student form). --}}
              <div class="col-md-12">
                <label class="form-label" for="student_ids">{{ __('Students') }} <span class="text-secondary font-weight-normal" data-seat-count></span></label>
                <select class="form-select tb-select2" id="student_ids" name="student_ids[]" multiple>
                  @foreach ($students as $s)
                    <option value="{{ $s->id }}" data-level="{{ $s->secondaryLevel() ?? ($s->level ? 'other' : '') }}" @selected(in_array($s->id, array_map('intval', (array) old('student_ids', [])), true))>{{ $s->displayName() }}@if ($s->levelName()) · {{ $s->levelName() }}@endif</option>
                  @endforeach
                </select>
                @error('student_ids')<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
              </div>
            @endunless
            <div class="col-md-12">
              <label class="form-label" for="remarks">{{ __('Remarks') }}</label>
              <input type="text" class="form-control" id="remarks" name="remarks" maxlength="255" value="{{ old('remarks', $class->remarks) }}">
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-money-bill"></i>{{ __('Fee & commission') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label" for="per_lesson">{{ __('Fee per lesson (RM)') }}</label>
              <input type="text" inputmode="decimal" autocomplete="off" class="form-control tb-num" id="per_lesson">
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="monthly_fee">{{ __('Fee (RM / month)') }} <span class="text-secondary font-weight-normal">· {{ __('each student') }}</span></label>
              <input type="text" inputmode="decimal" autocomplete="off" class="form-control tb-num" id="monthly_fee" name="monthly_fee" value="{{ old('monthly_fee', $class->monthly_fee) }}" required>
            </div>
            <div class="col-md-4">
              <label class="form-label tb-required" for="commission_percent">{{ __('Teacher commission (%)') }}</label>
              <input type="text" inputmode="decimal" autocomplete="off" class="form-control tb-num" id="commission_percent" name="commission_percent" value="{{ old('commission_percent', $class->commission_percent !== null ? rtrim(rtrim(number_format((float) $class->commission_percent, 2, '.', ''), '0'), '.') : '') }}" required>
              <div class="tb-help">{{ __('For each student who attends: fee / :n lessons x this %.', ['n' => $lessons]) }}</div>
            </div>
            @include('one_to_one._change_from')
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card tb-summary-card">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Class & fee summary') }}</h2></div>
        <div class="card-body">
          @php $line = fn ($id, $label) => '<div class="d-flex justify-content-between gap-3"><span class="text-secondary">'.e($label).'</span><strong class="text-end" id="'.$id.'">—</strong></div>'; @endphp
          <div class="tb-summary text-sm">
            {!! $line('sum-level', __('Form')) !!}
            {!! $line('sum-teacher', __('Teacher')) !!}
            {!! $line('sum-subject', __('Subject')) !!}
            {!! $line('sum-when', __('Day & time')) !!}
            {!! $line('sum-seats', __('Students')) !!}
            {!! $line('sum-fee', __('Fee / month').' (RM)') !!}
            {!! $line('sum-commission', __('Teacher gets per student per lesson').' (RM)') !!}
          </div>
          @if ($editing)
            <input type="hidden" name="is_active" value="0">
          @endif
          <div class="form-check form-switch ps-0 d-flex align-items-center mt-4">
            <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $class->is_active ?? true))>
            <label class="form-check-label mb-0" for="is_active">{{ __('Active') }}</label>
          </div>
          <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
            <a href="{{ $editing ? route('secondary.show', $class) : route('secondary.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
            <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="mt-4">@include('layouts.partials.class_clash')</div>
</form>
@if ($editing)
  <form method="POST" action="{{ route('secondary.destroy', $class) }}" class="mt-3 text-end" data-confirm="{{ __('Delete this class? Its students are taken out of it.') }}">
    @csrf @method('DELETE')
    <button type="submit" class="btn btn-sm btn-outline-danger mb-0"><i class="fas fa-trash-alt me-1"></i>{{ __('Delete class') }}</button>
  </form>
@endif

@include('one_to_one._calendar')
@endsection

@push('scripts')
<script>
  (function () {
    var el = function (id) { return document.getElementById(id); }, form = el('monthly_fee').form;
    var st = el('start_time'), et = el('end_time'), teacher = el('teacher_id'), level = el('level'), cap = el('capacity');
    var fee = el('monthly_fee'), per = el('per_lesson'), pct = el('commission_percent'), lessons = {{ $lessons }}, taken = {{ $editing ? $class->taken() : 0 }};
    var dayNames = @json(collect(\App\Models\OneToOneClass::DAYS)->map(fn ($n) => __($n)));
    var num = function (i) { return parseFloat(i.value) || 0; };
    function plus2(t) { if (!t) return ''; var p = t.split(':'), m = +p[0] * 60 + +p[1] + 120; return m < 1440 ? String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0') : ''; }
    function text(sel) { var o = sel.options[sel.selectedIndex]; return o && o.value ? o.text.trim() : ''; }
    function set(id, t) { el(id).textContent = t || '—'; }
    function update() {
      et.value = plus2(st.value);
      var n = el('student_ids') ? jQueryCount() : taken;
      set('sum-level', text(level).split(' · ')[0]); set('sum-teacher', text(teacher)); set('sum-subject', el('subject').value.trim());
      set('sum-when', [dayNames[el('day').value], st.value ? st.value + ' – ' + et.value : ''].filter(Boolean).join(' · '));
      set('sum-seats', n + ' / ' + (cap.value || '—'));
      set('sum-fee', num(fee).toFixed(2) + (n ? ' × ' + n + ' = ' + (num(fee) * n).toFixed(2) : ''));
      set('sum-commission', (num(fee) / lessons * num(pct) / 100).toFixed(2));
      var sc = document.querySelector('[data-seat-count]');
      if (sc) { sc.textContent = '· ' + n + ' / ' + (cap.value || 0); sc.classList.toggle('text-danger', n > +cap.value); }
    }
    function jQueryCount() { return Array.prototype.filter.call(el('student_ids').options, function (o) { return o.selected; }).length; }
    // Choosing the form fills in its seats.
    level.addEventListener('change', function () { cap.value = this.options[this.selectedIndex].dataset.seats; update(); });
    form.addEventListener('input', function (e) {
      if (e.target.matches('.tb-num') && /[^0-9.]/.test(e.target.value)) e.target.value = e.target.value.replace(/[^0-9.]/g, '');
      if (e.target === per && per.value !== '') fee.value = (num(per) * lessons).toFixed(2);
      if (e.target === fee) per.value = fee.value ? (num(fee) / lessons).toFixed(2) : '';
      update();
    });
    form.addEventListener('change', update);
    if (fee.value) per.value = (num(fee) / lessons).toFixed(2);
    if (window.jQuery && jQuery.fn.select2) jQuery('.tb-select2').select2({ width: '100%' }).on('change', update);
    // Pick on calendar: the teacher's free 2-hour times (1-to-1 and secondary classes shown busy).
    document.querySelector('[data-pick-calendar]').addEventListener('click', function () {
      tbCalendar.open({
        lesson: 120, help: @json(__('Click a free time: a secondary lesson is 2 hours.')),
        teacherId: teacher.value, teacherName: text(teacher), exceptSecondary: @json($class->id),
        teachers: Array.prototype.filter.call(teacher.options, function (o) { return o.value; }).map(function (o) { return { id: +o.value, name: o.text }; }),
        setTeacher: function (id) { teacher.value = id; if (window.jQuery) jQuery(teacher).trigger('change'); },
        from: el('start_date').value,
        chosen: function () { return { time: st.value, days: [+el('day').value] }; },
        pick: function (day, time) { el('day').value = day; st.value = time; update(); },
      });
    });
    update();
  })();
</script>
@endpush
