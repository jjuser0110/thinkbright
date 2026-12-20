@extends('layouts.app')

@section('title', __('Bath, lunch & tea break'))

@section('body')
<x-page-header :title="__('Bath, lunch & tea break')" :subtitle="__($date->format('l')).', '.$date->format('d M Y')">
{{-- Same date row as Daycare Attendance. Arrows move one week; Today stays in place (greyed out) when already on today. --}}
<form method="GET" action="{{ route('lunch.index') }}" class="tb-date-nav">
  <input type="hidden" name="tab" value="{{ $tab }}">
  <a href="{{ route('lunch.index', ['date' => $date->copy()->subWeek()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Previous week') }}" aria-label="{{ __('Previous week') }}"><i class="fa-solid fa-chevron-left"></i></a>
  <input type="date" name="date" class="form-control form-control-sm" value="{{ $date->toDateString() }}" onchange="this.form.submit()" aria-label="{{ __('Date') }}">
  <a href="{{ route('lunch.index', ['date' => $date->copy()->addWeek()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Next week') }}" aria-label="{{ __('Next week') }}"><i class="fa-solid fa-chevron-right"></i></a>
  @if ($date->isToday())
    <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true">{{ __('Today') }}</span>
  @else
    <a href="{{ route('lunch.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Today') }}</a>
  @endif
</form>
<a href="{{ route('lunch.week', ['week' => $date->copy()->startOfWeek()->toDateString()]) }}" id="back-to-week" class="btn btn-sm btn-outline-secondary mb-0 d-inline-flex align-items-center" style="height:2.125rem"><i class="fa-solid fa-arrow-left me-1"></i>{{ __('Back to week') }}</a>
</x-page-header>
{{-- Lists of the same day, in one form: switching keeps what is ticked, and Save saves lunch and tea break. Bath is to look at only. --}}
<nav class="tb-page-tabs" aria-label="{{ __('Page sections') }}" id="lunch-tabs">
  @foreach (['lunch' => __('Lunch'), 'tea' => __('Tea break'), 'bath' => __('Bath')] as $k => $n)
    <a href="{{ route('lunch.index', ['date' => $date->toDateString(), 'tab' => $k]) }}" data-tab="{{ $k }}" class="{{ $tab === $k ? 'active' : '' }}" @if ($tab === $k) aria-current="page" @endif>{{ $n }} · <span data-tab-count="{{ $k }}">{{ ['lunch' => '', 'tea' => $tea['count'], 'bath' => $baths->count()][$k] }}</span></a>
  @endforeach
</nav>
{{-- Mon-Fri of this week: tap a day to open its list. "+n / -n" = changed from the usual list on that date. --}}
<div class="row g-2 tb-day-strip">
  @foreach ($weekDays as $w)
    @php $sel = $w['date']->isSameDay($date); @endphp
    <div class="col">
      <a href="{{ route('lunch.index', ['date' => $w['date']->toDateString()]) }}" class="card h-100 text-decoration-none {{ $sel ? 'border border-2 border-primary' : '' }}">
        <div class="card-body p-2 p-md-3">
          <div class="d-flex justify-content-between align-items-start gap-1">
            <span class="text-sm {{ $sel ? 'text-primary font-weight-bold' : 'text-secondary' }}">{{ __($w['date']->format('D')) }} {{ $w['date']->format('d/m') }}</span>
            @if ($w['added'] || $w['cancelled'])<span class="badge bg-gradient-warning" data-pane="lunch" @if ($tab !== 'lunch') hidden @endif>@if ($w['added'])+{{ $w['added'] }}@endif @if ($w['cancelled'])-{{ $w['cancelled'] }}@endif</span>@endif
          </div>
          <div data-pane="lunch" @if ($tab !== 'lunch') hidden @endif>
            <div class="h4 mb-0 text-dark">{{ $w['count'] }} <span class="text-sm text-secondary font-weight-normal">{{ __('sets') }}</span></div>
            <div class="text-xs text-secondary">{{ $w['students'] }} {{ __('students') }}</div>
          </div>
          <div data-pane="tea" @if ($tab !== 'tea') hidden @endif>
            <div class="h4 mb-0 text-dark">{{ $w['tea'] }} <span class="text-sm text-secondary font-weight-normal">{{ __('portions') }}</span></div>
          </div>
          <div data-pane="bath" @if ($tab !== 'bath') hidden @endif>
            <div class="h4 mb-0 text-dark">{{ $w['bath'] }} <span class="text-sm text-secondary font-weight-normal">{{ __('students') }}</span></div>
          </div>
        </div>
      </a>
    </div>
  @endforeach
</div>
<form method="POST" action="{{ route('lunch.store') }}">
  @csrf
  <input type="hidden" name="date" value="{{ $date->toDateString() }}">
  <input type="hidden" name="tab" value="{{ $tab }}">
  {{-- Left: who eats, or who has tea break. Right: what lunch costs, and Save; stays in view. --}}
  <div class="row g-4 tb-form-layout">
    <div class="col-lg-7">
      <div class="card" data-pane="lunch" @if ($tab !== 'lunch') hidden @endif>
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Who eats') }}</h2><span class="text-sm text-secondary" id="people-count"></span></div>
        <div class="card-body">
          <p class="tb-overline mb-2">{{ __('Students (paid)') }} <span id="count-students"></span></p>
          {{-- Students who pay lunch every month first; anyone else eating pays the price typed here, on their bill. --}}
          @php
            [$withBL, $others] = $students->partition(fn ($s) => $s->paysLunchMonthly());
            [$othersIn, $othersOut] = $others->partition(fn ($s) => $pickedStudents->contains($s->id));
          @endphp
          <div class="tb-names">
          @foreach ($withBL->concat($othersIn) as $s)
            <div class="form-check">
              <input class="form-check-input tb-lunch" type="checkbox" name="student_ids[]" value="{{ $s->id }}" id="s{{ $s->id }}" data-group="students" @checked($pickedStudents->contains($s->id))>
              <label class="form-check-label" for="s{{ $s->id }}">{{ $s->name }}</label>
              @include('lunch._price', ['service' => 'lunch', 'field' => 'lunch_prices', 'on' => $pickedStudents->contains($s->id)])
            </div>
          @endforeach
          </div>
          @if ($withBL->concat($othersIn)->isEmpty())<x-empty :message="__('No students with lunch.')" icon="bath_lunch" class="py-3" />@endif
          @if ($othersOut->isNotEmpty())
            <details class="mt-3">
              <summary class="text-sm text-primary">+ {{ __('Someone else eats today') }} <span class="text-xs text-secondary">({{ $canCharge ? __('type the price: it goes on their bill') : __('not charged') }})</span></summary>
              <div class="mt-2 tb-names">
                @foreach ($othersOut as $s)
                  <div class="form-check">
                    <input class="form-check-input tb-lunch" type="checkbox" name="student_ids[]" value="{{ $s->id }}" id="s{{ $s->id }}" data-group="students">
                    <label class="form-check-label" for="s{{ $s->id }}">{{ $s->name }}</label>
                    @include('lunch._price', ['service' => 'lunch', 'field' => 'lunch_prices', 'on' => $pickedStudents->contains($s->id)])
                  </div>
                @endforeach
              </div>
            </details>
          @endif
          <p class="tb-overline mb-2 mt-4">{{ __('Teachers (free)') }} <span id="count-teachers"></span></p>
          <div class="tb-names">
          @foreach ($teachers as $t)
            <div class="form-check">
              <input class="form-check-input tb-lunch" type="checkbox" name="teacher_ids[]" value="{{ $t->id }}" id="t{{ $t->id }}" data-group="teachers" @checked($pickedTeachers->contains($t->id))>
              <label class="form-check-label" for="t{{ $t->id }}">{{ $t->name }}</label>
            </div>
          @endforeach
          </div>
          <div class="d-flex align-items-center gap-3 mt-4">
            <label class="tb-overline mb-0" for="extra_sets">{{ __('Extra people') }}</label>
            <input type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" class="form-control" style="width:5rem" id="extra_sets" name="extra_sets" value="{{ old('extra_sets', $day->extra_sets ?? 0) }}">
          </div>
        </div>
      </div>
      {{-- Who has tea break: ticked like lunch and saved with it. Anyone who does not pay for it monthly pays the price typed here. --}}
      <div class="card" data-pane="tea" @if ($tab !== 'tea') hidden @endif>
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Tea break') }}</h2><span class="text-sm text-secondary"><span id="tea-count">{{ $tea['count'] }}</span> {{ __('portions to prepare') }}</span></div>
        <div class="card-body">
          @if ($teaTicks)
            <input type="hidden" name="tea" value="1">
            @php
              [$teaIn, $teaOut] = $students->partition(fn ($s) => $s->takes('tea_break') || $teaPicked->contains($s->id));
            @endphp
            <p class="tb-overline mb-2">{{ __('Students (paid)') }} <span id="tea-students"></span></p>
            <div class="tb-names">
              @foreach ($teaIn as $s)
                <div class="form-check">
                  <input class="form-check-input tb-tea" type="checkbox" name="tea_student_ids[]" value="{{ $s->id }}" id="ts{{ $s->id }}" @checked($teaPicked->contains($s->id))>
                  <label class="form-check-label" for="ts{{ $s->id }}">{{ $s->name }}</label>
                  @include('lunch._price', ['service' => 'tea_break', 'field' => 'tea_prices', 'on' => $teaPicked->contains($s->id)])
                </div>
              @endforeach
            </div>
            @if ($teaIn->isEmpty())<p class="text-sm text-secondary mb-0">{{ __('No student has tea break every month yet.') }}</p>@endif
            @if ($teaOut->isNotEmpty())
              <details class="mt-3">
                <summary class="text-sm text-primary">+ {{ __('Someone else has tea break today') }} <span class="text-xs text-secondary">({{ $canCharge ? __('type the price: it goes on their bill') : __('not charged') }})</span></summary>
                <div class="mt-2 tb-names">
                  @foreach ($teaOut as $s)
                    <div class="form-check">
                      <input class="form-check-input tb-tea" type="checkbox" name="tea_student_ids[]" value="{{ $s->id }}" id="ts{{ $s->id }}">
                      <label class="form-check-label" for="ts{{ $s->id }}">{{ $s->name }}</label>
                      @include('lunch._price', ['service' => 'tea_break', 'field' => 'tea_prices', 'on' => $teaPicked->contains($s->id)])
                    </div>
                  @endforeach
                </div>
              </details>
            @endif
            <p class="tb-overline mb-2 mt-4">{{ __('Teachers (free)') }} <span id="tea-teachers"></span></p>
            <div class="tb-names">
              @foreach ($teachers as $t)
                <div class="form-check">
                  <input class="form-check-input tb-tea" type="checkbox" name="tea_teacher_ids[]" value="{{ $t->id }}" id="tt{{ $t->id }}" @checked($teaTeachers->contains($t->id))>
                  <label class="form-check-label" for="tt{{ $t->id }}">{{ $t->name }}</label>
                </div>
              @endforeach
            </div>
            <div class="d-flex align-items-center gap-3 mt-4">
              <label class="tb-overline mb-0" for="tea_extra">{{ __('Extra people') }}</label>
              <input type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" class="form-control" style="width:5rem" id="tea_extra" name="tea_extra" value="{{ old('tea_extra', $tea['extra']) }}">
            </div>
          @else
            <p class="text-sm mb-0">{{ $tea['students']->pluck('name')->implode(', ') ?: '—' }}</p>
          @endif
        </div>
      </div>
      {{-- Who has a bath: Bath, or Bath & Lunch, less those on leave. Nothing to tick or save. --}}
      <div class="card" data-pane="bath" @if ($tab !== 'bath') hidden @endif>
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Bath') }}</h2><span class="text-sm text-secondary">{{ $baths->count() }} {{ __('students') }}</span></div>
        <div class="card-body">
          <div class="tb-names text-sm">@foreach ($baths as $i => $s)<div class="py-1">{{ $i + 1 }}. {{ $s->name }}</div>@endforeach</div>
          @if ($baths->isEmpty())<p class="text-sm text-secondary mb-0">{{ __('No student has a bath on this day.') }}</p>@endif
          <p class="text-xs text-secondary mt-3 mb-0">{{ __('To look at only: students with Bath or Bath & Lunch, without those on leave.') }}</p>
        </div>
      </div>
    </div>
    <div class="col-lg-5" data-pane="lunch tea" @if ($tab === 'bath') hidden @endif>
      <div class="card tb-summary-card tb-lunch-buy">
        <div class="tb-card-head">
          <h2 class="tb-card-title"><span data-pane="lunch" @if ($tab !== 'lunch') hidden @endif>{{ __('Lunch expense') }}</span><span data-pane="tea" @if ($tab !== 'tea') hidden @endif>{{ __('Save') }}</span></h2>
          @if ($day?->is_auto)<span class="badge bg-gradient-info" title="{{ __('Filled in automatically with the usual people and food. Change and save if anything was different.') }}">{{ __('Auto') }}</span>@elseif (! $day)<x-status tone="warning" :label="__('Not saved yet')" />@endif
        </div>
        <div class="card-body row g-3">
          <div class="col-12 text-sm" data-pane="tea" @if ($tab !== 'tea') hidden @endif>{{ __('Lunch and tea break of this day are saved together. What you buy for tea break goes in Expenses.') }}</div>
          <div class="col-12" data-pane="lunch" @if ($tab !== 'lunch') hidden @endif>
            <table class="tb-items">
              <thead><tr><th>{{ __('Item') }}</th><th>{{ __('Sets') }}</th><th>{{ __('RM / set') }}</th><th class="text-end">{{ __('Amount (RM)') }}</th><th></th></tr></thead>
              <tbody id="lunch-lines">
                @foreach ($lines as $i => $l)
                  <tr class="tb-line">
                    <td><input type="text" class="form-control" name="items[{{ $i }}][name]" value="{{ $l['name'] }}" list="lunch-foods" maxlength="60" aria-label="{{ __('Item') }}"></td>
                    <td data-label="{{ __('Sets') }}"><input type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" class="form-control tb-sets" name="items[{{ $i }}][sets]" value="{{ $l['sets'] }}" aria-label="{{ __('Sets') }}"></td>
                    <td data-label="{{ __('RM / set') }}"><input type="text" inputmode="decimal" pattern="[0-9]*\.?[0-9]*" autocomplete="off" class="form-control tb-price" name="items[{{ $i }}][price]" value="{{ $l['price'] }}" aria-label="{{ __('RM / set') }}"></td>
                    <td data-label="{{ __('Amount (RM)') }}" class="text-end"><span class="tb-line-total"></span></td>
                    <td class="text-end"><button type="button" class="btn btn-link btn-sm p-0 m-0 text-secondary tb-del" style="font-size:1rem" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><i class="fa-solid fa-xmark"></i></button></td>
                  </tr>
                @endforeach
              </tbody>
              <tfoot><tr><td>{{ __('Total') }}</td><td><span id="lunch-sets"></span> {{ __('sets') }}</td><td></td><td class="text-end" id="lunch-total"></td><td></td></tr></tfoot>
            </table>
            <datalist id="lunch-foods">@foreach ($itemNames as $n)<option value="{{ $n }}">@endforeach</datalist>
            <button type="button" class="btn btn-sm btn-outline-primary mt-2 mb-0" id="add-line"><i class="fa-solid fa-plus me-1"></i>{{ __('Add Item') }}</button>
            <div class="text-xs text-warning mt-1" id="sets-warning"></div>
          </div>
          <div class="col-12" data-pane="lunch" @if ($tab !== 'lunch') hidden @endif>
            <label class="form-label" for="note">{{ __('Note') }}</label>
            <input type="text" class="form-control" id="note" name="note" maxlength="255" value="{{ old('note', $day->note ?? '') }}">
          </div>
          {{-- A saved day (by Auto or by hand) needs no Save: the button comes only after something is changed. --}}
          @php $isSaved = $day && ! $errors->any(); @endphp
          <div class="col-12 d-flex justify-content-end align-items-center">
            @if ($isSaved)<span id="lunch-saved" class="text-sm text-success"><i class="fa-solid fa-circle-check me-1"></i>{{ $day->is_auto ? __('Saved automatically') : __('Saved') }}</span>@endif
            <button class="btn bg-gradient-primary mb-0" id="save-lunch">{{ $day ? __('Save changes') : __('Save lunch & tea break') }}</button>
          </div>
          <div class="col-12 text-xs text-secondary" data-pane="lunch" @if ($tab !== 'lunch') hidden @endif>{{ __('Lunches stay unpaid until you pay the caterer.') }} <a href="{{ route('payment.index', ['month' => $date->format('Y-m'), 'tab' => 'lunch']) }}#caterer">{{ __('Pay caterer') }}</a></div>
        </div>
      </div>
    </div>
  </div>
</form>

<form method="POST" action="{{ route('lunch.auto') }}" class="card mt-4">
  @csrf
  <div class="card-body py-3">
    <div class="form-check form-switch mb-0">
      <input type="hidden" name="lunch_auto" value="0">
      <input class="form-check-input" type="checkbox" id="lunch_auto" name="lunch_auto" value="1" @checked(\App\Models\Setting::get('lunch_auto', 1)) onchange="this.form.submit()">
      <label class="form-check-label" for="lunch_auto">{{ __('Auto lunch every school day (Mon-Fri)') }}</label>
    </div>
    <div class="text-xs text-secondary">{{ __('Each weekday is filled in by itself with the usual people and the same food and price as last time. Open a day and save only if something was different.') }}</div>
  </div>
</form>

<script>
  (function () {
    var body = document.getElementById('lunch-lines'), n = body.querySelectorAll('tr').length;
    var savedNote = document.getElementById('lunch-saved'), saveBtn = document.getElementById('save-lunch'), asSaved = null;
    var teaExtra = document.getElementById('tea_extra');
    var warnTpl = @json(__(':bought sets bought for :people people.'));
    function update() {
      // A price is asked only from those who are ticked.
      document.querySelectorAll('.tb-meal-price').forEach(function (el) {
        var on = el.closest('.form-check').querySelector('.form-check-input').checked;
        el.hidden = !on; el.querySelector('input').disabled = !on;
      });
      var s = document.querySelectorAll('.tb-lunch[data-group=students]:checked').length,
          t = document.querySelectorAll('.tb-lunch[data-group=teachers]:checked').length,
          x = +document.getElementById('extra_sets').value || 0, people = s + t + x, sets = 0, total = 0;
      // The first food fills itself: people eating minus the other foods (until you type your own number).
      var rows = body.querySelectorAll('tr'), first = rows[0].querySelector('.tb-sets'), others = 0;
      rows.forEach(function (tr, i) { if (i) others += +tr.querySelector('.tb-sets').value || 0; });
      if (first.dataset.manual !== '1') first.value = Math.max(0, people - others);
      first.classList.toggle('border-info', first.dataset.manual !== '1');
      first.title = first.dataset.manual === '1' ? '' : @json(__('Filled in from the people eating. Type a number to change it.'));
      rows.forEach(function (tr) {
        var q = +tr.querySelector('.tb-sets').value || 0, p = +tr.querySelector('.tb-price').value || 0;
        sets += q; total += q * p;
        tr.querySelector('.tb-line-total').textContent = (q * p).toFixed(2);
      });
      document.getElementById('count-students').textContent = '· ' + s;
      document.getElementById('count-teachers').textContent = '· ' + t;
      document.getElementById('people-count').textContent = people + ' ' + @json(__('people eating'));
      document.getElementById('lunch-sets').textContent = sets;
      document.querySelector('[data-tab-count=lunch]').textContent = people;
      if (teaExtra) ['students', 'teachers'].forEach(function (g) {
        document.getElementById('tea-' + g).textContent = '· ' + document.querySelectorAll('.tb-tea[name="tea_' + g.slice(0, -1) + '_ids[]"]:checked').length;
      });
      if (teaExtra) document.getElementById('tea-count').textContent = document.querySelector('[data-tab-count=tea]').textContent = document.querySelectorAll('.tb-tea:checked').length + (+teaExtra.value || 0);
      document.getElementById('lunch-total').textContent = total.toFixed(2);
      document.getElementById('sets-warning').textContent = sets && sets !== people ? warnTpl.replace(':bought', sets).replace(':people', people) : '';
      if (savedNote) {
        var data = new URLSearchParams(new FormData(saveBtn.form)); data.delete('tab');
        var now = data.toString();
        if (asSaved === null) asSaved = now;
        saveBtn.disabled = now === asSaved;
        saveBtn.style.display = now === asSaved ? 'none' : '';
        savedNote.style.display = now === asSaved ? '' : 'none';
      }
    }
    // Tabs: show one list, and keep the tab when going to another day or back to the week.
    function showTab(tab) {
      document.querySelectorAll('[data-pane]').forEach(function (el) { el.hidden = el.dataset.pane.split(' ').indexOf(tab) < 0; });
      document.querySelectorAll('#lunch-tabs a').forEach(function (a) {
        var on = a.dataset.tab === tab;
        a.classList.toggle('active', on);
        if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
      });
      document.querySelectorAll('input[name=tab]').forEach(function (el) { el.value = tab; });
      document.querySelectorAll('.tb-day-strip a, .tb-date-nav a, #back-to-week').forEach(function (a) {
        var url = new URL(a.href); url.searchParams.set('tab', tab); a.href = url;
      });
      var here = new URL(location.href); here.searchParams.set('tab', tab); history.replaceState(null, '', here);
    }
    document.getElementById('lunch-tabs').addEventListener('click', function (e) {
      var a = e.target.closest('a');
      if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      showTab(a.dataset.tab);
    });
    showTab(@json($tab));
    // A price still missing: open the list it is in, so the browser can point at it.
    saveBtn.addEventListener('click', function () {
      var miss = saveBtn.form.querySelector('.tb-meal-price input:enabled:invalid');
      if (!miss) return;
      showTab(miss.closest('[data-pane]').dataset.pane);
      var more = miss.closest('details'); if (more) more.open = true;
    });
    document.getElementById('add-line').addEventListener('click', function () {
      var tr = body.querySelector('tr').cloneNode(true);
      tr.querySelectorAll('input').forEach(function (el) { el.value = ''; delete el.dataset.manual; el.classList.remove('border-info'); el.removeAttribute('title'); el.name = el.name.replace(/items\[\d+\]/, 'items[' + n + ']'); });
      n++; body.appendChild(tr); update();
    });
    body.addEventListener('click', function (e) {
      if (e.target.closest('.tb-del')) {
        var tr = e.target.closest('tr');
        if (body.querySelectorAll('tr').length > 1) { tr.remove(); } else { tr.querySelectorAll('input').forEach(function (el) { el.value = ''; }); }
        update();
      }
    });
    // Typing in the first food's sets keeps your number; clearing it goes back to automatic.
    [document.getElementById('extra_sets'), teaExtra].forEach(function (el) { if (el) el.addEventListener('input', function () { this.value = this.value.replace(/\D/g, ''); }); });
    body.addEventListener('input', function (e) {
      if (e.target.matches('.tb-sets')) e.target.value = e.target.value.replace(/\D/g, '');
      if (e.target.matches('.tb-price')) e.target.value = e.target.value.replace(/[^0-9.]/g, '');
      var first = body.querySelector('tr .tb-sets');
      if (e.target === first) first.dataset.manual = first.value === '' ? '0' : '1';
    });
    (function () {
      var rows = body.querySelectorAll('tr'), first = rows[0].querySelector('.tb-sets'), others = 0;
      rows.forEach(function (tr, i) { if (i) others += +tr.querySelector('.tb-sets').value || 0; });
      var people = document.querySelectorAll('.tb-lunch:checked').length + (+document.getElementById('extra_sets').value || 0);
      first.dataset.manual = first.value !== '' && +first.value !== Math.max(0, people - others) ? '1' : '0';
    })();
    document.addEventListener('input', update);
    document.addEventListener('change', update);
    update();
  })();
</script>
@endsection
