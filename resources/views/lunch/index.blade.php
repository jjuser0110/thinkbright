@extends('layouts.app')

@section('title', __('Lunch'))

@section('body')
<form method="GET" action="{{ route('lunch.index') }}" class="card mb-4">
  <div class="card-body py-3 d-flex gap-2 align-items-end">
    <div>
      <label class="form-label" for="date-pick">{{ __('Date') }}</label>
      <input type="date" class="form-control" id="date-pick" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()">
    </div>
    <div class="ms-auto text-end">
      @if ($day)
        <h5 class="mb-0">{{ $day->sets() }} {{ __('sets') }} · RM {{ number_format($day->total, 2) }}</h5>
        <span class="text-xs text-secondary">{{ __('Saved') }}: {{ count($day->student_ids) }} {{ __('students') }}, {{ count($day->teacher_ids) }} {{ __('teachers') }}@if ($day->extra_sets), {{ $day->extra_sets }} {{ __('extra') }}@endif</span>
      @else
        <span class="badge bg-gradient-warning">{{ __('Not saved yet: suggested list below') }}</span>
      @endif
    </div>
  </div>
</form>

<form method="POST" action="{{ route('lunch.store') }}">
  @csrf
  <input type="hidden" name="date" value="{{ $date->toDateString() }}">
  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="card-header pb-0"><h6 class="mb-0">{{ __('Students (paid)') }} <span class="text-sm text-secondary" id="count-students"></span></h6></div>
        <div class="card-body">
          @foreach ($students as $s)
            <div class="form-check">
              <input class="form-check-input tb-lunch" type="checkbox" name="student_ids[]" value="{{ $s->id }}" id="s{{ $s->id }}" data-group="students" @checked($pickedStudents->contains($s->id))>
              <label class="form-check-label" for="s{{ $s->id }}">{{ $s->name }}@unless ($s->bath_lunch) <span class="text-xs text-secondary">({{ __('no Bath & Lunch') }})</span>@endunless</label>
            </div>
          @endforeach
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card mb-4">
        <div class="card-header pb-0"><h6 class="mb-0">{{ __('Teachers (free)') }} <span class="text-sm text-secondary" id="count-teachers"></span></h6></div>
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
            <label class="form-label" for="extra_sets">{{ __('Extra sets') }}</label>
            <input type="number" min="0" class="form-control" id="extra_sets" name="extra_sets" value="{{ old('extra_sets', $day->extra_sets ?? 0) }}">
          </div>
          <div class="col-6">
            <label class="form-label" for="price_per_set">{{ __('Price per set (RM)') }}</label>
            <input type="number" step="0.01" min="0" class="form-control" id="price_per_set" name="price_per_set" value="{{ old('price_per_set', $price) }}" required>
          </div>
          <div class="col-12">
            <label class="form-label" for="note">{{ __('Note') }}</label>
            <input type="text" class="form-control" id="note" name="note" maxlength="255" value="{{ old('note', $day->note ?? '') }}">
          </div>
          <div class="col-12 d-flex justify-content-between align-items-center">
            <strong id="lunch-total"></strong>
            <button class="btn btn-primary mb-0">{{ __('Save lunch & expense') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>

@if ($recent->isNotEmpty())
<div class="card mt-4">
  <div class="card-header pb-0"><h6 class="mb-0">{{ __('Recent days') }}</h6></div>
  <div class="card-body">
    @foreach ($recent as $r)
      <a href="{{ route('lunch.index', ['date' => $r->date->toDateString()]) }}" class="d-flex justify-content-between text-sm border-bottom py-1">
        <span>{{ $r->date->format('D d/m/Y') }}</span><span>{{ $r->sets() }} {{ __('sets') }} · RM {{ number_format($r->total, 2) }}</span>
      </a>
    @endforeach
  </div>
</div>
@endif

<script>
  (function () {
    function update() {
      var s = document.querySelectorAll('.tb-lunch[data-group=students]:checked').length,
          t = document.querySelectorAll('.tb-lunch[data-group=teachers]:checked').length,
          x = +document.getElementById('extra_sets').value || 0,
          p = +document.getElementById('price_per_set').value || 0;
      document.getElementById('count-students').textContent = '· ' + s;
      document.getElementById('count-teachers').textContent = '· ' + t;
      document.getElementById('lunch-total').textContent = (s + t + x) + ' sets · RM ' + ((s + t + x) * p).toFixed(2);
    }
    document.querySelectorAll('.tb-lunch, #extra_sets, #price_per_set').forEach(function (el) { el.addEventListener('input', update); el.addEventListener('change', update); });
    update();
  })();
</script>
@endsection
