@extends('layouts.app')

@section('title', __('Transport').' · '.__('Driver schedule'))

@section('body')
@php
  $prevWeek = $weekStart->copy()->subWeek()->toDateString();
  $nextWeek = $weekStart->copy()->addWeek()->toDateString();
  $isThisWeek = $weekStart->isSameDay(now()->startOfWeek());
@endphp
{{-- Driver picker and date row stay on one line beside the title on tablet and desktop, like Lunch. --}}
@push('styles')<style>.tb-driver-nav { width: 13rem; height: 2.125rem; margin: 0; } @media (min-width: 576px) { .tb-driver-header .tb-page-actions { flex-wrap: nowrap; } }</style>@endpush
<x-page-header class="tb-driver-header" :title="__('Transport')" :subtitle="__('Driver schedule').' · '.$weekStart->format('d M').' – '.$weekStart->copy()->addDays(4)->format('d M Y')">
@if ($people->isNotEmpty())
{{-- Pick the driver (or teacher); the week stays the same. --}}
<form method="GET" action="{{ route('transport.driver') }}" class="mb-0">
  <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
  <select class="form-select form-select-sm tb-driver-nav" name="person" onchange="this.form.submit()" aria-label="{{ __('Driver') }}">
    <option value="all" @selected($person === 'all')>{{ __('All drivers') }} · {{ $counts->sum(fn ($c) => $c->sum()) }}</option>
    @foreach ($people as $key => $p)
      <option value="{{ $key }}" @selected($key === $person)>{{ $p['name'] }}@if ($p['is_teacher']) ({{ __('Teacher') }})@endif · {{ $counts[$key]->sum() }}</option>
    @endforeach
  </select>
</form>
@endif
{{-- Same date row as Lunch. Arrows move one week; Today stays in place (greyed out) when already on this week. --}}
<form method="GET" action="{{ route('transport.driver') }}" class="tb-date-nav">
  @if ($person)<input type="hidden" name="person" value="{{ $person }}">@endif
  <a href="{{ route('transport.driver', ['week' => $prevWeek, 'person' => $person]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Previous week') }}" aria-label="{{ __('Previous week') }}"><i class="fa-solid fa-chevron-left"></i></a>
  <input type="date" name="week" class="form-control form-control-sm" value="{{ $weekStart->toDateString() }}" onchange="this.form.submit()" aria-label="{{ __('Date') }}">
  <a href="{{ route('transport.driver', ['week' => $nextWeek, 'person' => $person]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Next week') }}" aria-label="{{ __('Next week') }}"><i class="fa-solid fa-chevron-right"></i></a>
  @if ($isThisWeek)
    <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true">{{ __('Today') }}</span>
  @else
    <a href="{{ route('transport.driver', ['person' => $person]) }}" class="btn btn-sm btn-outline-secondary">{{ __('Today') }}</a>
  @endif
</form>
</x-page-header>

@if ($away->isNotEmpty())
  <div class="alert tb-alert tb-alert-warning d-block mb-3" role="alert">
    <strong><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('Choose someone else for these pickups') }}</strong>
    <ul class="mb-0 ps-3 text-sm">
      @foreach ($away as $why => $on)<li>{{ $why }}: {{ $on }}</li>@endforeach
    </ul>
  </div>
@endif
@if ($people->isEmpty())
  <div class="card"><div class="card-body"><x-empty :message="__('No drivers yet.')" icon="transport" /></div></div>
@else
  {{-- Mon-Fri of this week for this driver (or all drivers): tap a day to see only that day, tap it again for the whole week. --}}
  <div class="row g-2 tb-day-strip">
    @foreach ($days as $key => $d)
      @php $sel = $only === $key; @endphp
      <div class="col">
        @if ($person === 'all')
          <div class="card h-100 {{ $d['date']->isToday() ? 'border border-primary' : '' }}">
            <div class="card-body p-2 p-md-3">
              <span class="text-sm text-secondary">{{ __($d['date']->format('D')) }} {{ $d['date']->format('d/m') }}</span>
              <div class="h4 mb-0 text-dark">{{ $d['count'] }} <span class="text-sm text-secondary font-weight-normal">{{ __('students') }}</span></div>
            </div>
          </div>
        @else
        <a href="{{ route('transport.driver', ['week' => $weekStart->toDateString(), 'person' => $person, 'day' => $sel ? null : $key]) }}" class="card h-100 text-decoration-none {{ $sel ? 'border border-2 border-primary' : '' }}">
          <div class="card-body p-2 p-md-3">
            <span class="text-sm {{ $sel ? 'text-primary font-weight-bold' : 'text-secondary' }}">{{ __($d['date']->format('D')) }} {{ $d['date']->format('d/m') }}</span>
            <div class="h4 mb-0 text-dark">{{ $d['count'] }} <span class="text-sm text-secondary font-weight-normal">{{ __('students') }}</span></div>
          </div>
        </a>
        @endif
      </div>
    @endforeach
  </div>
  @if ($person === 'all')
  {{-- All drivers: one row per driver / teacher who drives this week, pickups per day; the name opens their schedule. --}}
  @php $busy = $people->filter(fn ($p, $key) => $counts[$key]->sum() > 0); @endphp
  <div class="card">
    <div class="card-body">
      @if ($busy->isEmpty())
        <div class="text-sm text-secondary">{{ __('No pickups.') }}</div>
      @else
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead><tr>
              <th>{{ __('Driver') }}</th>
              @foreach ($days as $d)<th class="text-center">{{ __($d['date']->format('D')) }} {{ $d['date']->format('d/m') }}</th>@endforeach
              <th class="text-center">{{ __('Total') }}</th>
            </tr></thead>
            <tbody>
              @foreach ($busy as $key => $p)
                <tr>
                  <td>
                    <a href="{{ route('transport.driver', ['week' => $weekStart->toDateString(), 'person' => $key]) }}">{{ $p['name'] }}</a>@if ($p['is_teacher']) <span class="text-xs text-secondary">({{ __('Teacher') }})</span>@endif
                    @allbranches<span class="text-xs text-secondary"> · {{ $branches[$key] ?? '—' }}</span>@endallbranches
                  </td>
                  @foreach ($counts[$key] as $n)<td class="text-center {{ $n ? '' : 'text-secondary' }}">{{ $n }}</td>@endforeach
                  <td class="text-center font-weight-bold">{{ $counts[$key]->sum() }}</td>
                </tr>
              @endforeach
            </tbody>
            <tfoot><tr class="font-weight-bold">
              <td>{{ __('Total') }}</td>
              @foreach ($days as $d)<td class="text-center">{{ $d['count'] }}</td>@endforeach
              <td class="text-center">{{ $days->sum('count') }}</td>
            </tr></tfoot>
          </table>
        </div>
      @endif
    </div>
  </div>
  @else
  <p class="tb-help mb-3">{{ __('Tap a day to see only that day. "Change" affects that date only; the usual plan stays the same.') }}</p>

  {{-- Same as Lunch's whole-week list: one card per day in a single row, one numbered line per student. --}}
  @push('styles')<style>.tb-card-form .col-sm-3 { flex: 0 0 100%; max-width: 100%; } .tb-line { display: flex; justify-content: space-between; align-items: baseline; gap: .5rem; } .tb-line .tb-actions { gap: .5rem; } .tb-line .tb-actions i, .tb-line .tb-actions svg { font-size: .75rem; }</style>@endpush
  <div class="tb-week-grid">
    @foreach ($days as $key => $d)
      @continue($only && $only !== $key)
      @php $trips = $d['mine']->groupBy(fn ($r) => ($r['time'] ?? '—').'|'.($r['school'] ?? '—')); $active = fn ($list) => $list->reject(fn ($r) => $r['cancelled'] || $r['on_leave']); @endphp
      <div class="tb-day-col">
        <div class="card tb-day-card {{ $d['date']->isToday() ? 'tb-today' : '' }}">
          <div class="tb-card-head align-items-start">
            <a href="{{ route('transport.driver', ['week' => $weekStart->toDateString(), 'person' => $person, 'day' => $only === $key ? null : $key]) }}" class="text-decoration-none">
              <h6 class="tb-card-title mb-0">{{ __($d['date']->format('l')) }} · {{ $d['date']->format('d M') }}</h6>
              <span class="text-xs text-secondary">{{ __(':count trip(s)', ['count' => $trips->filter(fn ($l) => $active($l)->isNotEmpty())->count()]) }}@if ($only) · {{ $people[$person]['name'] }}@endif</span>
            </a>
            <span class="badge bg-primary">{{ $d['count'] }}</span>
          </div>
          <div class="card-body pt-2">
            @forelse ($trips as $tripKey => $list)
              @php $first = $list->first(); $tripId = 'trip-'.$key.'-'.md5($tripKey); @endphp
              {{-- Trip heading (same time and school) with its count; "Change whole trip" when it has more than one student. --}}
              <div class="tb-line {{ $loop->first ? '' : 'mt-2' }} mb-1">
                <span class="tb-overline">{{ $first['time'] ?? '—' }} · {{ $first['school'] ?? '—' }} ({{ $active($list)->count() }})</span>
                @if ($list->count() > 1)
                  <x-actions>
                    <button type="button" data-bs-toggle="collapse" data-bs-target="#{{ $tripId }}" title="{{ __('Change whole trip') }}" aria-label="{{ __('Change whole trip') }}"><x-icon name="edit" /></button>
                  </x-actions>
                @endif
              </div>
              @if ($list->count() > 1)
                <div class="collapse tb-card-form" id="{{ $tripId }}">
                  @include('transport._change', ['action' => route('transport.adjust_trip'), 'ids' => $list->map(fn ($r) => $r['assignment']->id), 'r' => null, 'date' => $d['date']])
                </div>
              @endif
              @foreach ($list as $r)
                @php $rowId = 'chg-'.$key.'-'.$r['assignment']->id; $adj = $r['adjustment']; $off = $r['cancelled'] || $r['on_leave']; @endphp
                <div class="tb-line text-sm {{ $off ? 'text-secondary' : '' }}">
                  <span>
                    {{ $loop->iteration }}. {{ $r['student'] }}
                    @if ($r['on_leave']) <span class="text-xs">{{ __($r['off_label']) }}</span>@endif
                    @if ($adj)
                      <x-status tone="warning" :label="__('Changed for this date')" />
                      <span class="text-xs">
                        @if ($r['cancelled'])
                          <strong>{{ __('No pickup') }}</strong>
                        @else
                          @if ($r['time'] !== $r['usual_time'])<span class="text-secondary">{{ __('usually :time', ['time' => $r['usual_time'] ?? '—']) }}</span>@endif
                          @if ($r['person'] !== $r['usual_person']) <span class="text-secondary">{{ __('usually :name', ['name' => $r['usual_person']]) }}</span>@endif
                        @endif
                        @if ($r['reason']) · {{ $r['reason'] }}@endif
                      </span>
                    @endif
                  </span>
                  <x-actions>
                    @if ($adj)
                      <form method="POST" action="{{ route('transport.adjust', $r['assignment']) }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="date" value="{{ $d['date']->toDateString() }}">
                        <button name="clear" value="1" title="{{ __('Undo') }}" aria-label="{{ __('Undo') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></button>
                      </form>
                    @endif
                    <button type="button" data-bs-toggle="collapse" data-bs-target="#{{ $rowId }}" title="{{ __('Change') }}" aria-label="{{ __('Change') }}"><x-icon name="edit" /></button>
                  </x-actions>
                </div>
                <div class="collapse tb-card-form" id="{{ $rowId }}">
                  @include('transport._change', ['action' => route('transport.adjust', $r['assignment']), 'ids' => collect(), 'r' => $r, 'date' => $d['date']])
                </div>
              @endforeach
            @empty
              <div class="text-sm text-secondary">{{ __('No pickups.') }}</div>
            @endforelse
          </div>
        </div>
      </div>
    @endforeach
  </div>
  @endif
@endif
@endsection
