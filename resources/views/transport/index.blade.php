@extends('layouts.app')

@section('title', __('Transport assignments'))

@section('body')
<div class="card mb-4">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <h6 class="mb-0">{{ __('Assignments') }}</h6>
    <div>
      <a href="{{ route('transport.daily') }}" class="btn btn-sm btn-outline-secondary mb-0">{{ __('Daily list') }}</a>
      <a href="{{ route('transport.create') }}" class="btn btn-sm btn-primary mb-0">{{ __('Add assignment') }}</a>
    </div>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="transport-table" class="table table-striped align-middle tb-list mb-0">
        <thead><tr><th>{{ __('Driver / teacher') }}</th><th>{{ __('Pickup time') }}</th><th>{{ __('School') }}</th><th>{{ __('Student') }}</th><th>{{ __('Days') }}</th><th>{{ __('Week') }}</th><th></th></tr></thead>
        <tbody>
          @foreach ($assignments as $a)
            <tr>
              <td class="text-sm">{{ $a->personName() ?? '—' }}@if ($a->teacher_id) <span class="badge bg-gradient-info">{{ __('Teacher') }}</span>@endif</td>
              <td class="text-sm text-nowrap">{{ $a->time() ?? '—' }}@unless ($a->pickup_time) <span class="text-xs text-secondary">({{ __('school time') }})</span>@endunless</td>
              <td class="text-sm">{{ $a->school?->name ?? '—' }}</td>
              <td class="text-sm">{{ $a->student?->name }}</td>
              <td class="text-sm">{{ $a->daysLabel() }}</td>
              <td class="text-sm">{{ $a->week_start ? $a->week_start->format('d M Y') : __('Every week') }}</td>
              <td class="text-end text-nowrap">
                <a href="{{ route('transport.edit', $a) }}" class="btn btn-sm btn-outline-secondary mb-0">{{ __('Edit') }}</a>
                <form method="POST" action="{{ route('transport.destroy', $a) }}" class="d-inline" onsubmit="return confirm('{{ __('Delete this assignment?') }}')">
                  @csrf @method('DELETE')
                  <button class="btn btn-sm btn-outline-danger mb-0">{{ __('Delete') }}</button>
                </form>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header pb-0"><h6 class="mb-0">{{ __('Drivers') }} <span class="text-xs text-secondary">({{ __('no login') }})</span></h6></div>
  <div class="card-body">
    @foreach ($drivers as $d)
      <form method="POST" action="{{ route('transport.driver.update', $d) }}" class="row g-2 align-items-center mb-2">
        @csrf @method('PUT')
        <div class="col-md-3"><input class="form-control form-control-sm" name="name" value="{{ $d->name }}" required></div>
        <div class="col-md-2"><input class="form-control form-control-sm" name="phone" value="{{ $d->phone }}" placeholder="{{ __('Phone') }}"></div>
        <div class="col-md-2"><input class="form-control form-control-sm" name="vehicle" value="{{ $d->vehicle }}" placeholder="{{ __('Vehicle') }}"></div>
        <div class="col-md-3"><input class="form-control form-control-sm" name="note" value="{{ $d->note }}" placeholder="{{ __('Note') }}"></div>
        <div class="col-md-1"><input type="hidden" name="is_active" value="0"><label class="text-xs mb-0"><input type="checkbox" name="is_active" value="1" @checked($d->is_active)> {{ __('Active') }}</label></div>
        <div class="col-md-1"><button class="btn btn-sm btn-outline-primary mb-0">{{ __('Save') }}</button></div>
      </form>
    @endforeach
    <form method="POST" action="{{ route('transport.driver.store') }}" class="row g-2 align-items-center mt-3">
      @csrf
      <div class="col-md-3"><input class="form-control form-control-sm" name="name" placeholder="{{ __('New driver name') }}" required></div>
      <div class="col-md-2"><input class="form-control form-control-sm" name="phone" placeholder="{{ __('Phone') }}"></div>
      <div class="col-md-2"><input class="form-control form-control-sm" name="vehicle" placeholder="{{ __('Vehicle') }}"></div>
      <div class="col-md-3"><input class="form-control form-control-sm" name="note" placeholder="{{ __('Note') }}"></div>
      <div class="col-md-2"><button class="btn btn-sm btn-primary mb-0">{{ __('Add driver') }}</button></div>
    </form>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#transport-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('No transport assignments yet.')]]])
@endsection
