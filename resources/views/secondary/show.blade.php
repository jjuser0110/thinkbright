@extends('layouts.app')

@section('title', $class->subject.' · '.$class->levelName())

@section('body')
<x-page-header :title="$class->subject.' · '.$class->levelName()" :subtitle="$class->dayName().' '.$class->timeRange().($class->teacher ? ' · '.$class->teacher->name : '')">
  <a href="{{ route('secondary.index') }}" class="btn btn-sm btn-outline-secondary mb-0">{{ __('Back') }}</a>
  <a href="{{ route('secondary.edit', $class) }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit class') }}</a>
</x-page-header>
<div class="tb-stats mb-4">
  <x-stat-card icon="students" :label="__('Students')" :value="$current->count().'/'.$class->capacity" :sub="$full ? __('Full') : __(':n seat(s) left', ['n' => $class->capacity - $current->count()])" :class="$full ? 'tb-stat-warn' : ''" />
  <x-stat-card icon="fees" :label="__('Fee / month')" :value="'RM '.number_format($class->monthly_fee, 2)" :sub="__('Teacher commission').' '.rtrim(rtrim(number_format((float) $class->commission_percent, 2), '0'), '.').'% · '.__('RM:amount per student per lesson', ['amount' => number_format($class->commissionPerStudent(), 2)])" />
  <x-stat-card icon="fa-calendar" :label="__('Period')" :value="$class->start_date->format('d M Y')" :sub="$class->end_date ? __('until :date', ['date' => $class->end_date->format('d M Y')]) : __('ongoing')" />
  @superadmin<x-stat-card icon="fa-code-branch" :label="__('Branch')" :value="$class->branch?->name ?? '—'" />@endsuperadmin
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Students in this class') }}</h2></div>
      <div class="card-body">
        <table class="table align-middle mb-0">
          <thead><tr><th>{{ __('Student') }}</th><th>{{ __('School') }}</th><th>{{ __('Since') }}</th><th class="text-end">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @forelse ($current as $i => $e)
              <tr>
                <td><a href="{{ route('student.show', $e->student_id) }}" class="tb-cell-title">{{ $i + 1 }}. {{ $e->student?->displayName() }}</a></td>
                <td class="text-sm">{{ $e->student?->school?->name ?? '—' }}</td>
                <td class="text-sm">{{ $e->start_date->format('d M Y') }}@if ($e->start_date->gt(today())) <span class="text-xs text-info">({{ __('starts later') }})</span>@endif</td>
                <td class="text-end">
                  <form method="POST" action="{{ route('secondary.leave', [$class, $e->id]) }}" class="d-inline" data-confirm="{{ __('Take :name out of this class from today?', ['name' => $e->student?->name]) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger mb-0">{{ __('Take out') }}</button>
                  </form>
                </td>
              </tr>
            @empty
              <tr><td colspan="4"><x-empty :message="__('No students yet. Add them on the right.')" icon="students" class="py-3" /></td></tr>
            @endforelse
          </tbody>
        </table>
        @if ($past->isNotEmpty())
          <details class="mt-3">
            <summary class="text-sm text-secondary">{{ __('Left the class (:n)', ['n' => $past->count()]) }}</summary>
            <ul class="text-sm mt-2 mb-0">
              @foreach ($past as $e)<li>{{ $e->student?->displayName() }} · {{ $e->start_date->format('d M Y') }} – {{ $e->end_date->format('d M Y') }}</li>@endforeach
            </ul>
          </details>
        @endif
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Add a student') }}</h2></div>
      <div class="card-body">
        @if ($full)
          <p class="text-sm text-warning mb-0"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('This class is full. Take someone out or raise the seats under Edit class.') }}</p>
        @else
          <form method="POST" action="{{ route('secondary.enrol', $class) }}">
            @csrf
            <x-field name="student_id" :label="__('Student')" required>
              <select class="form-select tb-select2" id="student_id" name="student_id" required>
                <option value="">{{ __('-- Select --') }}</option>
                {{-- Students of this Form first; another level shows ⚠ (still allowed). --}}
                @foreach ($candidates->sortBy(fn ($s) => [$s->secondaryLevel() === $class->level ? 0 : 1, $s->name]) as $s)
                  <option value="{{ $s->id }}" @selected(old('student_id') == $s->id)>{{ $s->displayName() }}{{ $s->levelName() ? ' · '.$s->levelName() : '' }}{{ $s->level && $s->secondaryLevel() !== $class->level ? ' ⚠ '.__('not :level', ['level' => $class->levelName()]) : '' }}</option>
                @endforeach
              </select>
            </x-field>
            <x-field name="start_date" :label="__('From')" class="mt-3" required>
              <input type="date" class="form-control" id="start_date" name="start_date" value="{{ old('start_date', today()->max($class->start_date)->toDateString()) }}" required>
            </x-field>
            <div class="mt-3">@include('layouts.partials.class_clash')</div>
            <button type="submit" class="btn btn-primary w-100 mt-3 mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add to class') }}</button>
          </form>
        @endif
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  if (window.jQuery && jQuery.fn.select2) jQuery('.tb-select2').select2({ width: '100%' });
</script>
@endpush
