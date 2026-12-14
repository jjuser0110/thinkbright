@extends('layouts.app')

@section('title', __('Lunch'))

@section('body')
<x-page-header :title="__('Lunch')" :subtitle="__($date->format('l')).', '.$date->format('d M Y')">
{{-- Same date row as Daycare Attendance. Arrows move one week; Today stays in place (greyed out) when already on today. --}}
<form method="GET" action="{{ route('lunch.index') }}" class="tb-date-nav">
  <a href="{{ route('lunch.index', ['date' => $date->copy()->subWeek()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Previous week') }}" aria-label="{{ __('Previous week') }}"><i class="fa-solid fa-chevron-left"></i></a>
  <input type="date" name="date" class="form-control form-control-sm" value="{{ $date->toDateString() }}" onchange="this.form.submit()" aria-label="{{ __('Date') }}">
  <a href="{{ route('lunch.index', ['date' => $date->copy()->addWeek()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Next week') }}" aria-label="{{ __('Next week') }}"><i class="fa-solid fa-chevron-right"></i></a>
  @if ($date->isToday())
    <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true">{{ __('Today') }}</span>
  @else
    <a href="{{ route('lunch.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Today') }}</a>
  @endif
</form>
<a href="{{ route('lunch.week', ['week' => $date->copy()->startOfWeek()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary mb-0 d-inline-flex align-items-center" style="height:2.125rem"><i class="fa-solid fa-arrow-left me-1"></i>{{ __('Back to week') }}</a>
</x-page-header>
{{-- Mon-Fri of this week: tap a day to open its list. "+n / -n" = changed from the usual list on that date. --}}
<div class="row g-2 tb-day-strip">
  @foreach ($weekDays as $w)
    @php $sel = $w['date']->isSameDay($date); @endphp
    <div class="col">
      <a href="{{ route('lunch.index', ['date' => $w['date']->toDateString()]) }}" class="card h-100 text-decoration-none {{ $sel ? 'border border-2 border-primary' : '' }}">
        <div class="card-body p-2 p-md-3">
          <div class="d-flex justify-content-between align-items-start gap-1">
            <span class="text-sm {{ $sel ? 'text-primary font-weight-bold' : 'text-secondary' }}">{{ __($w['date']->format('D')) }} {{ $w['date']->format('d/m') }}</span>
            @if ($w['added'] || $w['cancelled'])<span class="badge bg-gradient-warning">@if ($w['added'])+{{ $w['added'] }}@endif @if ($w['cancelled'])-{{ $w['cancelled'] }}@endif</span>@endif
          </div>
          <div class="h4 mb-0 text-dark">{{ $w['count'] }} <span class="text-sm text-secondary font-weight-normal">{{ __('sets') }}</span></div>
          <div class="text-xs text-secondary">{{ $w['students'] }} {{ __('students') }}</div>
        </div>
      </a>
    </div>
  @endforeach
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h6 class="mb-0">{{ __($date->format('l')) }}, {{ $date->format('d M Y') }}</h6>
  <div class="text-end">
    @if ($day)
      <span class="text-sm">@if ($day->is_auto)<span class="badge bg-gradient-info me-1" title="{{ __('Filled in automatically with the usual people and food. Change and save if anything was different.') }}">{{ __('Auto') }}</span>@endif{{ $day->boughtSets() }} {{ __('sets') }} · RM {{ number_format($day->total, 2) }}</span>
      @if ($day->items)<div class="text-xs text-secondary">{{ $day->linesText() }}</div>@endif
    @else
      <x-status tone="warning" :label="__('Not saved yet: suggested list below')" />
    @endif
  </div>
</div>

<form method="POST" action="{{ route('lunch.store') }}">
  @csrf
  <input type="hidden" name="date" value="{{ $date->toDateString() }}">
  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Students (paid)') }} <span class="text-sm text-secondary" id="count-students"></span></h6></div>
        <div class="card-body">
          {{-- Bath & Lunch students first; anyone else eating is charged per meal on their bill. --}}
          @php
            [$withBL, $others] = $students->partition(fn ($s) => $s->bath_lunch);
            [$othersIn, $othersOut] = $others->partition(fn ($s) => $pickedStudents->contains($s->id));
          @endphp
          @foreach ($withBL->concat($othersIn) as $s)
            <div class="form-check">
              <input class="form-check-input tb-lunch" type="checkbox" name="student_ids[]" value="{{ $s->id }}" id="s{{ $s->id }}" data-group="students" @checked($pickedStudents->contains($s->id))>
              <label class="form-check-label" for="s{{ $s->id }}">{{ $s->name }}@unless ($s->bath_lunch) <span class="badge bg-gradient-warning ms-1">RM {{ number_format($mealPrice, 2) }} {{ __('per meal') }}</span>@endunless</label>
            </div>
          @endforeach
          @if ($withBL->concat($othersIn)->isEmpty())<x-empty :message="__('No students with Bath & Lunch.')" icon="bath_lunch" class="py-3" />@endif
          @if ($othersOut->isNotEmpty())
            <details class="mt-3">
              <summary class="text-sm text-primary">+ {{ __('Someone else eats today') }} <span class="text-xs text-secondary">({{ __('no Bath & Lunch: RM :price a meal, added to their bill', ['price' => number_format($mealPrice, 2)]) }})</span></summary>
              <div class="mt-2">
                @foreach ($othersOut as $s)
                  <div class="form-check">
                    <input class="form-check-input tb-lunch" type="checkbox" name="student_ids[]" value="{{ $s->id }}" id="s{{ $s->id }}" data-group="students">
                    <label class="form-check-label" for="s{{ $s->id }}">{{ $s->name }}</label>
                  </div>
                @endforeach
              </div>
            </details>
          @endif
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card mb-4">
        <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Teachers (free)') }} <span class="text-sm text-secondary" id="count-teachers"></span></h6></div>
        <div class="card-body">
          @foreach ($teachers as $t)
            <div class="form-check">
              <input class="form-check-input tb-lunch" type="checkbox" name="teacher_ids[]" value="{{ $t->id }}" id="t{{ $t->id }}" data-group="teachers" @checked($pickedTeachers->contains($t->id))>
              <label class="form-check-label" for="t{{ $t->id }}">{{ $t->name }}</label>
            </div>
          @endforeach
        </div>
      </div>
      <div class="card">
        <div class="card-body row g-3">
          <div class="col-6">
            <label class="form-label" for="extra_sets">{{ __('Extra people') }}</label>
            <input type="number" min="0" class="form-control" id="extra_sets" name="extra_sets" value="{{ old('extra_sets', $day->extra_sets ?? 0) }}">
          </div>
          <div class="col-6 align-self-end text-sm" id="people-count"></div>
          <div class="col-12">
            <label class="form-label mb-1">{{ __('What was bought') }}</label>
            <div class="text-xs text-secondary mb-1">{{ __("The first food's sets fill in from the people eating; other foods are taken from it.") }}</div>
            <table class="table table-sm align-middle mb-1">
              <thead><tr><th>{{ __('Food') }}</th><th style="width:5rem">{{ __('Sets') }}</th><th style="width:6.5rem">{{ __('RM / set') }}</th><th class="text-end" style="width:5.5rem">RM</th><th style="width:1.5rem"></th></tr></thead>
              <tbody id="lunch-lines">
                @foreach ($lines as $i => $l)
                  <tr class="tb-line">
                    <td><input type="text" class="form-control form-control-sm" name="items[{{ $i }}][name]" value="{{ $l['name'] }}" list="lunch-foods" placeholder="{{ __('e.g. Economy rice') }}" maxlength="60" aria-label="{{ __('Food') }}"></td>
                    <td><input type="number" min="0" class="form-control form-control-sm tb-sets" name="items[{{ $i }}][sets]" value="{{ $l['sets'] }}" aria-label="{{ __('Sets') }}"></td>
                    <td><input type="number" step="0.01" min="0" class="form-control form-control-sm tb-price" name="items[{{ $i }}][price]" value="{{ $l['price'] }}" aria-label="{{ __('RM / set') }}"></td>
                    <td class="text-end tb-line-total"></td>
                    <td><button type="button" class="btn btn-link btn-sm p-0 m-0 text-secondary tb-del" title="{{ __('Remove') }}">&times;</button></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
            <datalist id="lunch-foods">@foreach ($itemNames as $n)<option value="{{ $n }}">@endforeach</datalist>
            <button type="button" class="btn btn-sm btn-outline-primary mb-0" id="add-line"><i class="fa-solid fa-plus me-1"></i>{{ __('Add food') }}</button>
            <div class="text-xs text-warning mt-1" id="sets-warning"></div>
          </div>
          <div class="col-12">
            <label class="form-label" for="bank_account_id">{{ __('Paid from') }}</label>
            <select class="form-select" id="bank_account_id" name="bank_account_id">
              @foreach ($bankAccounts as $acc)
                <option value="{{ $acc->id }}" @selected((string) old('bank_account_id', $paidFrom) === (string) $acc->id)>{{ trim(($acc->bank?->name ?? '').' '.$acc->account_name) }}{{ $acc->account_no ? ' ('.$acc->account_no.')' : '' }}</option>
              @endforeach
              <option value="" @selected((string) old('bank_account_id', $paidFrom) === '')>{{ __('Cash (not from a bank account)') }}</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label" for="note">{{ __('Note') }}</label>
            <input type="text" class="form-control" id="note" name="note" maxlength="255" value="{{ old('note', $day->note ?? '') }}">
          </div>
          <div class="col-12 d-flex justify-content-between align-items-center">
            <strong id="lunch-total"></strong>
            <button class="btn bg-gradient-primary mb-0">{{ __('Save lunch & expense') }}</button>
          </div>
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
    <div class="text-xs text-secondary">{{ __('Each weekday is filled in by itself with the usual people, the same food and price as last time, and the same bank. Open a day and save only if something was different.') }}</div>
  </div>
</form>

@if ($recent->isNotEmpty())
<div class="card mt-4">
  <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Recent days') }}</h6></div>
  <div class="card-body">
    @foreach ($recent as $r)
      <a href="{{ route('lunch.index', ['date' => $r->date->toDateString()]) }}" class="d-flex justify-content-between text-sm border-bottom py-1">
        <span>{{ $r->date->format('D d/m/Y') }}</span><span>@if ($r->is_auto)<span class="badge badge-sm bg-gradient-info me-1">{{ __('Auto') }}</span>@endif{{ $r->items ? $r->linesText() : $r->sets().' '.__('sets') }} · RM {{ number_format($r->total, 2) }}</span>
      </a>
    @endforeach
  </div>
</div>
@endif

<script>
  (function () {
    var body = document.getElementById('lunch-lines'), n = body.querySelectorAll('tr').length;
    var warnTpl = @json(__(':bought sets bought for :people people.'));
    function update() {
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
      document.getElementById('lunch-total').textContent = sets + ' ' + @json(__('sets')) + ' · RM ' + total.toFixed(2);
      document.getElementById('sets-warning').textContent = sets && sets !== people ? warnTpl.replace(':bought', sets).replace(':people', people) : '';
    }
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
    body.addEventListener('input', function (e) {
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
