@extends('layouts.app')

@section('title', __('Lunch').' · '.__('Week'))

@section('body')
<x-page-header :title="__('Lunch')" :subtitle="__('Week').' · '.$weekStart->format('d M').' – '.$weekStart->copy()->addDays(4)->format('d M Y')">
  @include('one_to_one._week_nav')
  <a href="{{ route('lunch.index', ['date' => now()->isWeekday() ? now()->toDateString() : $weekStart->toDateString()]) }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-pen me-1"></i>{{ __('Edit a day') }}</a>
</x-page-header>
<p class="tb-help mb-3">{{ __('Press Edit on a day to add or remove names for that date. It does not change the usual plan.') }}</p>

{{-- Counts for the week: tap a day to show its list alone. --}}
<div class="row g-2 tb-day-strip">
  @foreach ($days as $key => $d)
    <div class="col">
      <a href="{{ request()->fullUrlWithQuery(['day' => $only === $key ? null : $key]) }}" class="card text-center text-decoration-none h-100 {{ $only === $key ? 'border border-primary' : '' }} {{ $d['date']->isToday() ? 'tb-today' : '' }}">
        <div class="card-body p-2">
          <div class="tb-overline">{{ __($d['date']->format('l')) }}</div>
          <div class="text-xs text-secondary">{{ $d['date']->format('d M') }}</div>
          <div class="h4 mb-0">{{ $d['count'] }}</div>
          <div class="text-xs text-secondary">{{ __('sets') }}</div>
        </div>
      </a>
    </div>
  @endforeach
</div>

{{-- One equal card per school day: title, count line, names, then Edit. --}}
<div class="tb-week-grid">
  @foreach ($days as $key => $d)
    @continue($only && $only !== $key)
      <div class="card tb-day-card {{ $d['date']->isToday() ? 'tb-today' : '' }}">
        <div class="tb-card-head align-items-start">
          <div>
            <h2 class="tb-card-title mb-0">{{ __($d['date']->format('l')) }} <span class="text-secondary fw-normal">· {{ $d['date']->format('d M') }}</span></h2>
            <span class="text-xs text-secondary">
              @if (! $d['saved']) {{ __('Usual list') }} @elseif ($d['auto']) {{ __('Usual list') }} ({{ __('Auto') }}) @else {{ __('Changed for this date') }} @endif
            </span>
          </div>
          <span class="badge bg-primary">{{ $d['count'] }}</span>
        </div>
        <div class="card-body">
          <p class="text-xs text-secondary mb-2">{{ $d['students']->count() }} {{ __('Students') }} · {{ $d['teachers']->count() }} {{ __('Teachers') }}</p>
          <p class="tb-overline mb-1">{{ __('Students') }} ({{ $d['students']->count() }})</p>
          @forelse ($d['students'] as $i => $s)
            <div class="text-sm">{{ $i + 1 }}. {{ $s->name }}@if (isset($s->bath_lunch) && ! $s->bath_lunch) <span class="badge bg-gradient-warning ms-1">{{ __('per meal') }}</span>@endif</div>
          @empty
            <div class="text-sm text-secondary">—</div>
          @endforelse
          @if ($d['teachers']->isNotEmpty())
            <p class="tb-overline mb-1 mt-2">{{ __('Teachers') }} ({{ $d['teachers']->count() }})</p>
            @foreach ($d['teachers'] as $t)<div class="text-sm">{{ $t->name }}</div>@endforeach
          @endif
          @if ($d['extra'])
            <p class="text-sm mt-2 mb-0">{{ __('Extra') }}: {{ $d['extra'] }}</p>
          @endif
        </div>
        <div class="card-footer">
          <a href="{{ route('lunch.index', ['date' => $key]) }}" class="btn btn-sm btn-outline-primary w-100 mb-0" title="{{ __('Add or remove for this date') }}"><i class="fa-solid fa-pen me-1"></i>{{ __('Edit') }}</a>
        </div>
      </div>
  @endforeach
</div>
@endsection
