@extends('layouts.app')

@section('title', __('Daycare Attendance'))

@push('styles')
<style>
  .tb-month th, .tb-month td { padding: .25rem .3rem !important; font-size: .72rem; text-align: center; white-space: nowrap; }
  .tb-month td.tb-name, .tb-month th.tb-name { text-align: left; position: sticky; left: 0; background: var(--bs-body-bg, #fff); z-index: 1; }
  .tb-month .tb-weekend { background: rgba(131,146,171,.08); }
</style>
@endpush

@section('body')
@php $sym = ['present' => ['✓', 'text-success'], 'absent' => ['✗', 'text-danger'], 'leave' => ['L', 'text-secondary']]; @endphp
<x-page-header :title="__('Daycare Attendance')" :subtitle="__($month->format('F')).' '.$month->format('Y')">
<form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
  <input type="month" name="month" class="form-control form-control-sm" style="max-width:11rem" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" aria-label="{{ __('Month') }}">
</form>
</x-page-header>

<div class="card">
  <div class="card-header pb-0">
    <h6 class="tb-card-title">{{ __('Daycare Attendance') }} · {{ __($month->format('F')) }} {{ $month->format('Y') }}</h6>
    <p class="tb-help mb-0">{{ __('✓ attended, ✗ absent, L on leave. "Days" is what the bill uses. Click a day to change it.') }}</p>
  </div>
  <div class="card-body table-responsive">
    <table class="table table-bordered tb-month mb-0">
      <thead>
        <tr>
          <th class="tb-name">{{ __('Student') }}</th>
          @foreach ($days as $d)
            <th class="{{ $d->isWeekend() ? 'tb-weekend' : '' }}">
              @if ($d->lte(today()))<a href="{{ route('daycare_attendance.index', ['date' => $d->toDateString()]) }}" class="text-body">{{ $d->day }}</a>@else{{ $d->day }}@endif
              <div class="text-secondary" style="font-size:.6rem">{{ __($d->format('D')) }}</div>
            </th>
          @endforeach
          <th>{{ __('Days') }}</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($students as $s)
          @php $row = $marks->get($s->id, collect()); @endphp
          <tr>
            <td class="tb-name"><a href="{{ route('student.show', $s) }}" class="text-body">{{ $s->name }}</a></td>
            @foreach ($days as $d)
              @php $m = $row->get($d->day); @endphp
              <td class="{{ $d->isWeekend() ? 'tb-weekend' : '' }} {{ $m ? $sym[$m->status][1] : '' }}" @if ($m?->note) title="{{ $m->note }}" @endif>{{ $m ? $sym[$m->status][0] : '' }}</td>
            @endforeach
            <td class="font-weight-bold">{{ $row->where('status', 'present')->count() }}</td>
          </tr>
        @empty
          <tr><td colspan="{{ $days->count() + 2 }}"><x-empty :message="__('No daycare students.')" icon="daycare" /></td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</div>
@endsection
