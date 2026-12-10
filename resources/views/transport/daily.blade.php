@extends('layouts.app')

@section('title', __('Transport'))

@section('body')
<x-page-header :title="__('Transport')" :subtitle="__($date->format('l')).', '.$date->format('d M Y')">
  <button type="button" class="btn btn-sm btn-outline-secondary mb-0" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</button>
</x-page-header>
<form method="GET" action="{{ route('transport.daily') }}" class="card mb-4 no-print">
  <div class="card-body py-3 d-flex gap-2 align-items-end flex-wrap">
    <div>
      <label class="form-label" for="date-pick">{{ __('Date') }}</label>
      <input type="date" class="form-control" id="date-pick" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()">
    </div>
  </div>
</form>
<p class="tb-help no-print mb-3">{{ __('Each student is picked up once a day. "Change" affects this date only; the usual plan stays the same.') }}</p>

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
                    @if ($r['on_leave'])<x-status tone="info" :label="__('On leave')" />@endif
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
