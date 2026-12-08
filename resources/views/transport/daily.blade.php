@extends('layouts.app')

@section('title', __('Transport today'))

@section('body')
<form method="GET" action="{{ route('transport.daily') }}" class="card mb-4">
  <div class="card-body py-3 d-flex gap-2 align-items-end flex-wrap">
    <div>
      <label class="form-label" for="date-pick">{{ __('Date') }}</label>
      <input type="date" class="form-control" id="date-pick" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()">
    </div>
    <a href="{{ route('transport.index') }}" class="btn btn-outline-secondary mb-0 ms-auto">{{ __('Assignments & drivers') }}</a>
    <button type="button" class="btn btn-outline-secondary mb-0" onclick="window.print()">{{ __('Print') }}</button>
  </div>
</form>

@php $byPerson = $rows->groupBy('person'); @endphp
@forelse ($byPerson as $person => $list)
  <div class="card mb-3">
    <div class="card-header pb-0 d-flex justify-content-between">
      <h6 class="mb-0">{{ $person }} @if ($list->first()['is_teacher'])<span class="badge bg-gradient-info ms-1">{{ __('Teacher') }}</span>@endif</h6>
      <span class="text-sm text-secondary">{{ $list->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->count() }} {{ __('student(s)') }}</span>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Student') }}</th><th>{{ __('School / area') }}</th><th></th><th class="no-print">{{ __('Change this day') }}</th></tr></thead>
          <tbody>
            @foreach ($list as $r)
              <tr class="{{ $r['cancelled'] || $r['on_leave'] ? 'text-secondary' : '' }}">
                <td class="text-sm text-nowrap">{{ __(\App\Models\TransportAssignment::PERIODS[$r['period']]) }} {{ $r['time'] ?? '—' }}</td>
                <td class="text-sm">{{ $r['student'] }}</td>
                <td class="text-sm">{{ $r['school'] ?? '—' }}@if ($r['area'])<br><span class="text-xs text-secondary">{{ $r['area'] }}</span>@endif</td>
                <td class="text-xs">
                  @if ($r['on_leave'])<span class="badge bg-gradient-secondary">{{ __('On leave') }}</span>@endif
                  @if ($r['cancelled'])<span class="badge bg-gradient-warning">{{ __('No pickup') }}</span>@endif
                  @if ($r['adjustment'] && ! $r['cancelled'])<span class="badge bg-gradient-info">{{ __('Changed') }}</span>@endif
                  @if ($r['note'])<br>{{ $r['note'] }}@endif
                </td>
                <td class="no-print">
                  <form method="POST" action="{{ route('transport.adjust', $r['assignment']) }}" class="d-flex gap-1 align-items-center">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <input type="time" name="pickup_time" class="form-control form-control-sm" style="width:7rem" value="{{ $r['adjustment']?->pickup_time ? substr($r['adjustment']->pickup_time, 0, 5) : '' }}" title="{{ __('Pickup time') }}">
                    <select name="person" class="form-select form-select-sm" style="width:9rem" title="{{ __('Driver / teacher') }}">
                      <option value="">{{ __('Same person') }}</option>
                      @include('transport._person_options', ['selected' => $r['adjustment'] ? ($r['adjustment']->driver_id ? 'd'.$r['adjustment']->driver_id : ($r['adjustment']->teacher_id ? 't'.$r['adjustment']->teacher_id : null)) : null])
                    </select>
                    <label class="text-xs text-nowrap mb-0"><input type="checkbox" name="cancelled" value="1" @checked($r['cancelled'])> {{ __('No pickup') }}</label>
                    <button class="btn btn-sm btn-outline-primary mb-0">{{ __('Save') }}</button>
                    @if ($r['adjustment'])<button name="clear" value="1" class="btn btn-sm btn-link mb-0">{{ __('Reset') }}</button>@endif
                  </form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
@empty
  <div class="card"><div class="card-body text-sm text-secondary">{{ __('No pickups on this day.') }}</div></div>
@endforelse
@endsection
