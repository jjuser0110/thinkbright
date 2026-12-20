@extends('layouts.app')

@section('title', $result ? __('Edit result') : __('Add result'))

@section('body')
<x-page-header :title="$result ? __('Edit result') : __('Add result')" :subtitle="$student->displayName()" />
@php $lines = array_values(old('subjects', $rows)) ?: [[]]; @endphp
<form method="POST" action="{{ $result ? route('student_result.update', [$student, $result->id]) : route('student_result.store', $student) }}">
  @csrf
  @if ($result) @method('PUT') @endif
  <x-form-layout :title="__('Student results')" icon="results" :back="route('student_result.show', $student)">
    <x-slot:aside>
      <div class="tb-summary text-sm" id="result-summary">
        <div class="d-flex justify-content-between gap-3"><span class="text-secondary">{{ __('Student') }}</span><strong class="text-end">{{ $student->name }}</strong></div>
        <div class="d-flex justify-content-between gap-3"><span class="text-secondary">{{ __('Month') }}</span><strong class="text-end" data-summary-of="month">—</strong></div>
        <div class="d-flex justify-content-between gap-3"><span class="text-secondary">{{ __('Exam') }}</span><strong class="text-end" data-summary-of="exam">—</strong></div>
        <div class="d-flex justify-content-between gap-3"><span class="text-secondary">{{ __('Subjects filled in') }}</span><strong class="text-end" data-filled>0</strong></div>
        <div class="d-flex justify-content-between gap-3 d-none" data-average-row><span class="text-secondary">{{ __('Average mark') }}</span><strong class="text-end" data-average></strong></div>
      </div>
    </x-slot:aside>
    <div class="row g-3">
      <div class="col-md-5">
        <label class="form-label tb-required" for="month">{{ __('Month') }}</label>
        <input type="month" class="form-control @error('month') is-invalid @enderror" id="month" name="month" value="{{ old('month', ($result?->month ?? now())->format('Y-m')) }}" max="{{ now()->format('Y-m') }}" required>
        @error('month')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div class="col-md-7">
        <label class="form-label" for="exam">{{ __('Exam name') }}</label>
        <input type="text" class="form-control" id="exam" name="exam" value="{{ old('exam', $result?->exam) }}" maxlength="100" placeholder="{{ __('e.g. Mid-year exam') }}" autocomplete="off">
      </div>
      <div class="col-12">
        <p class="tb-help mb-2">{{ __('Type the mark, the grade or both. A subject left empty is not saved.') }}</p>
        @error('subjects')<p class="text-sm text-danger mb-2">{{ $message }}</p>@enderror
        @foreach ($errors->get('subjects.*') as $messages)<p class="text-sm text-danger mb-2">{{ $messages[0] }}</p>@break @endforeach
        <div class="row g-2 text-xs font-weight-bold mb-1"><div class="col-5">{{ __('Subject') }}</div><div class="col-3">{{ __('Mark') }}</div><div class="col-3">{{ __('Grade') }}</div></div>
        <div id="result-lines">
          @foreach ($lines as $i => $l)
            <div class="row g-2 mb-2 align-items-center" data-line>
              <div class="col-5"><input type="text" class="form-control" name="subjects[{{ $i }}][subject]" value="{{ $l['subject'] ?? '' }}" list="subject-names" maxlength="60" autocomplete="off" aria-label="{{ __('Subject') }}"></div>
              <div class="col-3"><input type="text" inputmode="decimal" pattern="[0-9]*\.?[0-9]*" class="form-control" name="subjects[{{ $i }}][mark]" value="{{ $l['mark'] ?? '' }}" autocomplete="off" aria-label="{{ __('Mark') }}" data-mark></div>
              <div class="col-3"><input type="text" class="form-control" name="subjects[{{ $i }}][grade]" value="{{ $l['grade'] ?? '' }}" maxlength="5" autocomplete="off" aria-label="{{ __('Grade') }}"></div>
              <div class="col-1 text-end"><button type="button" class="btn btn-link btn-sm p-0 m-0 text-secondary" data-remove title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><i class="fa-solid fa-xmark"></i></button></div>
            </div>
          @endforeach
        </div>
        <datalist id="subject-names">@foreach ($subjects as $short => $full)<option value="{{ $short }}">{{ $full }}</option>@endforeach</datalist>
        <button type="button" class="btn btn-sm btn-outline-primary mb-0" id="add-subject"><i class="fa-solid fa-plus me-1"></i>{{ __('Add subject') }}</button>
      </div>
      <div class="col-12">
        <label class="form-label" for="note">{{ __('Note') }}</label>
        <input type="text" class="form-control" id="note" name="note" value="{{ old('note', $result?->note) }}" maxlength="255" autocomplete="off">
      </div>
    </div>
  </x-form-layout>
</form>
@if ($result && $result->canDelete(auth()->user()))
  <form method="POST" action="{{ route('student_result.destroy', [$student, $result->id]) }}" class="mt-3" onsubmit="return confirm(@js(__('Delete this result? It cannot be brought back.')))">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn btn-sm btn-outline-danger mb-0"><i class="fa-regular fa-trash-can me-1"></i>{{ __('Delete this result') }}</button>
  </form>
@endif

@push('scripts')
<script>
  (function () {
    var box = document.getElementById('result-lines'), n = box.children.length;
    // Summary: subjects with a mark or grade (the ones that are saved), and the average of the marks.
    var summary = document.getElementById('result-summary');
    function count() {
      var filled = 0, marks = [];
      box.querySelectorAll('[data-line]').forEach(function (line) {
        var mark = line.querySelector('[data-mark]').value.trim(), grade = line.querySelector('[name$="[grade]"]').value.trim();
        if (mark !== '' || grade !== '') filled++;
        if (mark !== '' && !isNaN(mark)) marks.push(parseFloat(mark));
      });
      summary.querySelector('[data-filled]').textContent = filled;
      summary.querySelector('[data-average-row]').classList.toggle('d-none', !marks.length);
      summary.querySelector('[data-average]').textContent = marks.length ? Math.round(marks.reduce(function (a, b) { return a + b; }, 0) / marks.length * 10) / 10 : '';
    }
    document.getElementById('add-subject').addEventListener('click', function () {
      var line = box.querySelector('[data-line]').cloneNode(true);
      line.querySelectorAll('input').forEach(function (i) { i.value = ''; i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); });
      n++;
      box.appendChild(line);
      line.querySelector('input').focus();
    });
    box.addEventListener('click', function (e) {
      var button = e.target.closest('[data-remove]');
      if (!button) return;
      var line = button.closest('[data-line]');
      if (box.children.length > 1) line.remove();
      else line.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      count();
    });
    box.addEventListener('input', function (e) {
      if (e.target.hasAttribute('data-mark')) e.target.value = e.target.value.replace(/[^0-9.]/g, '');
      count();
    });
    count();
  })();
</script>
@endpush
@endsection
