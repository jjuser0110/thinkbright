{{-- Teacher load (like "Teachers: 1-to-1 classes a week"): 1-to-1 classes and students each teacher has now. Click = that teacher. Expects $route, $teacherId. --}}
@php
  $running = \App\Models\OneToOneClass::currentlyActive()->whereNotNull('teacher_id')->with('teacher')->get();
  $load = $running->groupBy('teacher_id')->map(fn ($cs) => (object) ['teacher' => $cs->first()->teacher, 'classes' => $cs->count(), 'students' => $cs->pluck('student_id')->unique()->count()])
      ->filter(fn ($l) => $l->teacher)->sortByDesc('classes')->values();
@endphp
@if ($load->isNotEmpty())
<div class="card mb-4">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Teachers: 1-to-1 classes a week') }}</h2>
  </div>
  <div class="card-body pt-3">
    <div class="tb-chip-grid">
      @foreach ($load as $l)
        <a href="{{ route($route, $teacherId == $l->teacher->id ? [] : ['teacher_id' => $l->teacher->id]) }}" class="tb-chip-card {{ $teacherId == $l->teacher->id ? 'active' : '' }}">
          <div class="tb-cell-title">{{ $l->teacher->name }}</div>
          <div class="tb-cell-sub">
            <span class="font-weight-bold">{{ $l->classes }}</span> {{ __('class(es)') }}
            · {{ trans_choice(':count student|:count students', $l->students, ['count' => $l->students]) }}
          </div>
        </a>
      @endforeach
    </div>
  </div>
</div>
@endif
