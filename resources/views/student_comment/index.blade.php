@extends('layouts.app')

@section('title', __('Student Comments'))

@section('body')
<div class="card">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div>
      <h6 class="mb-0">{{ __('Student Comments') }}</h6>
      <p class="text-xs text-secondary mb-0">{{ __('A few lines for each student this month: progress, and what to work on. Add a note any time something is worth telling the parent. Parents see both in their login.') }}</p>
    </div>
    <form method="GET" class="d-flex gap-2 align-items-center">
      <input type="month" class="form-control form-control-sm" name="month" value="{{ sprintf('%04d-%02d', $year, $month) }}" max="{{ now()->format('Y-m') }}" aria-label="{{ __('Month') }}" onchange="this.form.submit()">
    </form>
  </div>
  <div class="card-body">
    @if ($students->isEmpty())
      <p class="text-sm text-secondary mb-0">{{ __('No 1-to-1 students this month.') }}</p>
    @else
      {{-- The monthly boxes below belong to this form (form="monthly-form"); each note has its own small form. --}}
      <form id="monthly-form" method="POST" action="{{ route('student_comment.store') }}">
        @csrf
        <input type="hidden" name="month" value="{{ sprintf('%04d-%02d', $year, $month) }}">
      </form>
      @php $isThisMonth = $year === now()->year && $month === now()->month; @endphp
      @foreach ($students as $s)
        <div class="border rounded p-3 mb-3">
          <label class="form-label mb-1" for="comment_{{ $s->student->id }}">
            {{ $s->student->name }}@if ($s->student->c_name) {{ $s->student->c_name }}@endif
            <span class="text-xs text-secondary">· {{ $s->subjects }}</span>
            @if (isset($comments[$s->student->id]))<i class="fa-solid fa-check text-success ms-1" title="{{ __('Written') }}"></i>@endif
          </label>
          <textarea class="form-control" id="comment_{{ $s->student->id }}" name="comment[{{ $s->student->id }}]" form="monthly-form" rows="3" maxlength="2000" placeholder="{{ __('Monthly comment') }}">{{ old('comment.'.$s->student->id, $comments[$s->student->id] ?? '') }}</textarea>

          @foreach ($notes[$s->student->id] ?? [] as $n)
            <div class="d-flex justify-content-between align-items-start text-sm mt-2">
              <span><span class="text-xs text-secondary"><i class="fa-solid fa-note-sticky me-1"></i>{{ $n->created_at->format('d M') }}</span> {{ $n->note }}</span>
              <form method="POST" action="{{ route('student_comment.note_destroy', $n->id) }}" onsubmit="return confirm('{{ __('Delete this note?') }}')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-link text-danger p-0 m-0 text-xs" title="{{ __('Delete') }}"><i class="fas fa-trash-alt"></i></button>
              </form>
            </div>
          @endforeach
          @if ($isThisMonth)
            <form method="POST" action="{{ route('student_comment.note') }}" class="d-flex gap-2 mt-2">
              @csrf
              <input type="hidden" name="student_id" value="{{ $s->student->id }}">
              <input type="text" class="form-control form-control-sm" name="note" maxlength="500" placeholder="{{ __('Add a note (any time)') }}" aria-label="{{ __('Add a note (any time)') }}" required>
              <button type="submit" class="btn btn-sm btn-outline-primary mb-0 text-nowrap">{{ __('Add note') }}</button>
            </form>
          @endif
        </div>
      @endforeach
      <button type="submit" form="monthly-form" class="btn bg-gradient-primary mb-0">{{ __('Save monthly comments') }}</button>
    @endif
  </div>
</div>
@endsection
