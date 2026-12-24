@extends('layouts.app')

@section('title', __('My Leave'))

@section('body')
<x-page-header :subtitle="__('Apply for leave and see what is left this year.')" :title="__('My Leave')" />
<div class="row g-4">
  <div class="col-lg-5">
    @include('my_leave._balances')

    <div class="card mt-4">
      <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Apply for leave') }}</h6></div>
      <div class="card-body">
        <form method="POST" action="{{ route('my_leave.store') }}" enctype="multipart/form-data">
          @csrf
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label tb-required" for="type">{{ __('Leave type') }}</label>
              <select class="form-select" id="type" name="type" required>
                @foreach (\App\Models\LeaveApplication::TYPES as $key => $label)
                  <option value="{{ $key }}" @selected(old('type') === $key)>{{ __($label) }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-6">
              <label class="form-label tb-required" for="start_date">{{ __('From') }}</label>
              <input type="date" class="form-control" id="start_date" name="start_date" value="{{ old('start_date') }}" required>
            </div>
            <div class="col-6">
              <label class="form-label tb-required" for="end_date">{{ __('To') }}</label>
              <input type="date" class="form-control" id="end_date" name="end_date" value="{{ old('end_date') }}" required>
            </div>
            <div class="col-12">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="half_day" name="half_day" value="1" @checked(old('half_day'))>
                <label class="form-check-label" for="half_day">{{ __('Half day (single date only)') }}</label>
              </div>
              @if (\App\Models\LeaveApplication::knowsHalves())
                <select class="form-select mt-2" id="half" name="half" aria-label="{{ __('Morning or afternoon') }}" hidden disabled>
                  @foreach (\App\Models\LeaveApplication::HALVES as $key => $label)
                    <option value="{{ $key }}" @selected(old('half') === $key)>{{ __($label) }}</option>
                  @endforeach
                </select>
              @endif
              <p class="text-xs text-secondary mb-0" id="days-preview"></p>
            </div>
            <div class="col-12">
              <label class="form-label" for="reason">{{ __('Reason') }}</label>
              <textarea class="form-control" id="reason" name="reason" rows="3">{{ old('reason') }}</textarea>
            </div>
            <div class="col-12">
              <label class="form-label" for="mc">{{ __('MC (for sick leave)') }}</label>
              <input type="file" class="form-control" id="mc" name="mc" accept="image/*,.pdf">
              <div class="form-text">{{ __('Photo or PDF, up to 5 MB. You can also add it later.') }}</div>
              @error('mc')<div class="text-danger text-xs">{{ $message }}</div>@enderror
            </div>
          </div>
          <button type="submit" class="btn bg-gradient-primary mt-3 mb-0">{{ __('Submit application') }}</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('My applications') }}</h6></div>
      <div class="card-body">
        <div class="table-responsive">
          <table id="my-leave-table" class="table table-striped align-middle tb-list mb-0">
            <thead>
              <tr>
                <th>{{ __('Type') }}</th>
                <th>{{ __('Dates') }}</th>
                <th class="text-center">{{ __('Days') }}</th>
                <th>{{ __('Status') }}</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              @foreach ($applications as $a)
                <tr>
                  <td class="text-sm">{{ $a->typeLabel() }}</td>
                  <td class="text-sm">{{ $a->dateRange() }}@if ($a->reason)<br><span class="text-xs text-secondary">{{ \Illuminate\Support\Str::limit($a->reason, 60) }}</span>@endif</td>
                  <td class="text-sm text-center">{{ rtrim(rtrim((string) $a->days, '0'), '.') }}</td>
                  <td class="text-sm">
                    <span class="tb-pill tb-pill-{{ $a->status }}">{{ __(ucfirst($a->status)) }}</span>
                    @if ($a->admin_remarks)<br><span class="text-xs text-secondary">{{ $a->admin_remarks }}</span>@endif
                  </td>
                  <td class="text-end">
                    @if ($a->mc_path)
                      <a href="{{ route('my_leave.mc', $a) }}" target="_blank" class="text-xs d-block mb-1"><i class="fa-solid fa-file-medical me-1"></i>{{ __('View MC') }}</a>
                    @endif
                    @if ($a->type === 'sick' && in_array($a->status, ['pending', 'approved'], true))
                      <form method="POST" action="{{ route('my_leave.upload_mc', $a) }}" enctype="multipart/form-data" class="mb-1">
                        @csrf
                        <label class="btn btn-link text-xs p-0 m-0">
                          <i class="fa-solid fa-upload me-1"></i>{{ $a->mc_path ? __('Change MC') : __('Upload MC') }}
                          <input type="file" name="mc" accept="image/*,.pdf" class="d-none" onchange="this.form.submit()">
                        </label>
                      </form>
                    @endif
                    @if ($a->status === 'pending')
                      <form method="POST" action="{{ route('my_leave.cancel', $a) }}" data-confirm="{{ __('Cancel this application?') }}">
                        @csrf
                        <button type="submit" class="btn btn-link text-danger text-xs p-0 m-0">{{ __('Cancel') }}</button>
                      </form>
                    @endif
                  </td>
                </tr>
          @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

@push('scripts')
<script>
  // Preview the days the application will use: Mon–Fri, and a weekend day with a class.
  (function () {
    var s = document.getElementById('start_date'), e = document.getElementById('end_date'), h = document.getElementById('half_day'), out = document.getElementById('days-preview');
    var half = document.getElementById('half'), weekend = @json($weekendDays);   // 6 = Saturday, 7 = Sunday
    function update() {
      if (half) { half.hidden = half.disabled = !h.checked; }
      if (s.value && !e.value) e.value = s.value;
      if (!s.value || !e.value) { out.textContent = ''; return; }
      var d = new Date(s.value + 'T00:00:00'), end = new Date(e.value + 'T00:00:00'), n = 0;
      while (d <= end) { var w = d.getDay(); if ((w !== 0 && w !== 6) || weekend.indexOf(w || 7) !== -1) n++; d.setDate(d.getDate() + 1); }
      if (h.checked && s.value === e.value && n === 1) n = 0.5;
      out.textContent = @json(__('Days of leave used:')) + ' ' + n;
    }
    [s, e, h].forEach(function (el) { el.addEventListener('change', update); });
    update();
  })();
</script>
@endpush
@include('layouts.partials.datatables', ['table' => '#my-leave-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('No leave applications yet.')]]])
@endsection
