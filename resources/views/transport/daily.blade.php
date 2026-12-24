@extends('layouts.app')

@section('title', __('Transport'))

@section('body')
<x-page-header :title="__('Transport')" :subtitle="__($date->format('l')).', '.$date->format('d M Y')">
{{-- Same date row as Lunch. Arrows move one day; Today stays in place (greyed out) when already on today. --}}
<form method="GET" action="{{ route('transport.daily') }}" class="tb-date-nav no-print">
  <a href="{{ route('transport.daily', ['date' => $date->copy()->subDay()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Previous day') }}" aria-label="{{ __('Previous day') }}"><i class="fa-solid fa-chevron-left"></i></a>
  <input type="date" name="date" class="form-control form-control-sm" value="{{ $date->toDateString() }}" onchange="this.form.submit()" aria-label="{{ __('Date') }}">
  <a href="{{ route('transport.daily', ['date' => $date->copy()->addDay()->toDateString()]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Next day') }}" aria-label="{{ __('Next day') }}"><i class="fa-solid fa-chevron-right"></i></a>
  @if ($date->isToday())
    <span class="btn btn-sm btn-outline-secondary disabled" aria-hidden="true">{{ __('Today') }}</span>
  @else
    <a href="{{ route('transport.daily') }}" class="btn btn-sm btn-outline-secondary">{{ __('Today') }}</a>
  @endif
</form>
<button type="button" class="btn btn-sm btn-outline-secondary mb-0 d-inline-flex align-items-center no-print" style="height:2.125rem" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
</x-page-header>
{{-- Mon-Fri of this week: tap a day to open its pickups. --}}
<div class="row g-2 tb-day-strip no-print">
  @foreach ($weekDays as $w)
    @php $sel = $w['date']->isSameDay($date); @endphp
    <div class="col">
      <a href="{{ route('transport.daily', ['date' => $w['date']->toDateString()]) }}" class="card h-100 text-decoration-none {{ $sel ? 'border border-2 border-primary' : '' }}">
        <div class="card-body p-2 p-md-3">
          <span class="text-sm {{ $sel ? 'text-primary font-weight-bold' : 'text-secondary' }}">{{ __($w['date']->format('D')) }} {{ $w['date']->format('d/m') }}</span>
          <div class="h4 mb-0 text-dark">{{ $w['count'] }} <span class="text-sm text-secondary font-weight-normal">{{ __('students') }}</span></div>
        </div>
      </a>
    </div>
  @endforeach
</div>
<p class="tb-help no-print mb-3">{{ __('Each student is picked up once a day. "Change" affects this date only; the usual plan stays the same.') }}</p>

@php $away = $rows->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->pluck('person_warning')->filter()->unique(); @endphp
@if ($away->isNotEmpty())
  <div class="alert tb-alert tb-alert-warning d-block mb-3 no-print" role="alert">
    <strong><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('Choose someone else for these pickups') }}</strong>
    <ul class="mb-0 ps-3 text-sm">
      @foreach ($away as $why)<li>{{ $why }}</li>@endforeach
    </ul>
  </div>
@endif
@forelse (\App\Support\TransportList::trips($rows) as $person => $trips)
  @php $all = $trips->flatten(1); @endphp
  <div class="card mb-3">
    <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h6 class="tb-card-title">{{ $person }} @if ($all->first()['is_teacher'])<span class="badge bg-gradient-info ms-1">{{ __('Teacher') }}</span>@endif</h6>
      <span class="text-sm text-secondary">{{ __(':count student(s)', ['count' => $all->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->count()]) }} · {{ __(':count trip(s)', ['count' => $trips->count()]) }}</span>
    </div>
    <div class="card-body pt-2">
      @foreach ($trips as $key => $list)
        @php $first = $list->first(); $tripId = 'trip-'.md5($person.$key); @endphp
        <div class="border rounded-3 p-2 mb-2">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="text-sm">
              <strong>{{ $first['time'] ?? '—' }}</strong> · {{ $first['school'] ?? '—' }}
              @if ($first['area'])<span class="text-xs text-secondary"> · {{ $first['area'] }}</span>@endif
              <span class="badge bg-light text-dark ms-1">{{ __(':count student(s)', ['count' => $list->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->count()]) }}</span>
            </div>
            @if ($list->count() > 1)
              <button type="button" class="btn btn-sm btn-outline-primary mb-0 no-print" data-bs-toggle="collapse" data-bs-target="#{{ $tripId }}">{{ __('Change whole trip') }}</button>
            @endif
          </div>
          @if ($list->count() > 1)
            <div class="collapse no-print" id="{{ $tripId }}">
              @include('transport._change', ['action' => route('transport.adjust_trip'), 'ids' => $list->map(fn ($r) => $r['assignment']->id), 'r' => null])
            </div>
          @endif
          <table class="table table-sm align-middle mb-0 mt-1">
            <tbody>
              @foreach ($list as $r)
                @php $rowId = 'chg-'.$r['assignment']->id; $adj = $r['adjustment']; @endphp
                <tr class="{{ $r['cancelled'] || $r['on_leave'] ? 'text-secondary' : '' }}">
                  <td class="text-sm" style="width:30%">{{ $r['student'] }}@if ($r['note'])<span class="d-block text-xs text-secondary">{{ $r['note'] }}</span>@endif</td>
                  <td class="text-xs">
                    @if ($r['on_leave'])<x-status tone="info" :label="__($r['off_label'])" />@endif
                    @if ($adj)
                      <x-status tone="warning" :label="__('Today only')" />
                      @if ($r['cancelled'])
                        <strong>{{ __('No pickup') }}</strong>
                      @else
                        @if ($r['time'] !== $r['usual_time'])<strong>{{ $r['time'] }}</strong> <span class="text-secondary">({{ __('usually :time', ['time' => $r['usual_time'] ?? '—']) }})</span>@endif
                        @if ($r['person'] !== $r['usual_person']) · {{ __('by :name', ['name' => $r['person']]) }} <span class="text-secondary">({{ __('usually :name', ['name' => $r['usual_person']]) }})</span>@endif
                      @endif
                      @if ($r['reason']) · {{ $r['reason'] }}@endif
                    @endif
                  </td>
                  <td class="text-end text-nowrap no-print">
                    @if ($adj)
                      <form method="POST" action="{{ route('transport.adjust', $r['assignment']) }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                        <button name="clear" value="1" class="btn btn-sm btn-link mb-0 px-1">{{ __('Undo') }}</button>
                      </form>
                    @endif
                    <button type="button" class="btn btn-sm btn-outline-secondary mb-0" data-bs-toggle="collapse" data-bs-target="#{{ $rowId }}">{{ __('Change') }}</button>
                  </td>
                </tr>
                <tr class="collapse no-print" id="{{ $rowId }}">
                  <td colspan="3">@include('transport._change', ['action' => route('transport.adjust', $r['assignment']), 'ids' => collect(), 'r' => $r])</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endforeach
    </div>
  </div>
@empty
  <div class="card"><div class="card-body"><x-empty :message="__('No pickups on this day.')" icon="transport" /></div></div>
@endforelse
@endsection
