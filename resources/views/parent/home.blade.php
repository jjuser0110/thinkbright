@extends('layouts.app')

@section('title', __('My children'))

@section('body')
@if (! $child)
  <div class="card"><div class="card-body text-sm text-secondary">{{ __('No children are linked to this login yet. Please contact the centre.') }}</div></div>
@else
@if ($children->count() > 1)
  <div class="btn-group mb-4 flex-wrap" role="group" aria-label="{{ __('Child') }}">
    @foreach ($children as $c)
      <a href="{{ route('parent.home', ['child' => $c->id]) }}" class="btn btn-sm mb-0 {{ $c->id === $child->id ? 'bg-gradient-primary text-white' : 'btn-outline-secondary' }}">{{ $c->name }}</a>
    @endforeach
  </div>
@endif

<div class="card mb-4">
  <div class="card-header pb-0 d-flex justify-content-between align-items-start">
    <div>
      <h5 class="mb-0">{{ $child->name }}@if ($child->c_name) <span class="text-secondary">{{ $child->c_name }}</span>@endif</h5>
      <p class="text-sm text-secondary mb-0">{{ __('Weekly timetable') }}</p>
    </div>
    <a href="{{ route('parent.timetable', $child->id) }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</a>
  </div>
  <div class="card-body">
    @include('student._timetable')
    @if ($makeups->isNotEmpty())
      <p class="text-xs text-uppercase text-secondary font-weight-bold mt-3 mb-1">{{ __('Make-up / cover lessons') }}</p>
      @foreach ($makeups as $m)
        <div class="text-sm mb-1">{{ $m->makeup_date->format('D d M') }} · {{ $m->timeRange() }} · {{ $m->oneToOneClass?->subject }} · {{ $m->teacher?->name }}</div>
      @endforeach
    @endif
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-5">
    {{-- Leave --}}
    <div class="card mb-4">
      <div class="card-header pb-0"><h6 class="mb-0">{{ __('Apply leave for :name', ['name' => $child->name]) }}</h6></div>
      <div class="card-body">
        <form method="POST" action="{{ route('parent.leave.store', $child->id) }}">
          @csrf
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label" for="start_date">{{ __('From') }}</label>
              <input type="date" class="form-control" id="start_date" name="start_date" min="{{ now()->toDateString() }}" value="{{ old('start_date', now()->toDateString()) }}" required>
            </div>
            <div class="col-6">
              <label class="form-label" for="end_date">{{ __('To') }}</label>
              <input type="date" class="form-control" id="end_date" name="end_date" min="{{ now()->toDateString() }}" value="{{ old('end_date', now()->toDateString()) }}" required>
            </div>
            <div class="col-12">
              <label class="form-label" for="reason">{{ __('Reason') }}</label>
              <input type="text" class="form-control" id="reason" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="{{ __('e.g. Sick, family trip') }}" required>
            </div>
          </div>
          <button type="submit" class="btn bg-gradient-primary mt-3 mb-0">{{ __('Apply leave') }}</button>
        </form>

        @if ($leaves->isNotEmpty())
          <hr class="horizontal dark my-3">
          @foreach ($leaves as $l)
            <div class="d-flex justify-content-between align-items-center text-sm mb-2">
              <div>{{ $l->dateRange() }}<br><span class="text-xs text-secondary">{{ $l->reason }}</span></div>
              @if ($l->start_date->gt(today()))
                <form method="POST" action="{{ route('parent.leave.destroy', $l->id) }}" onsubmit="return confirm('{{ __('Cancel this leave?') }}')">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn btn-sm btn-outline-danger mb-0">{{ __('Cancel') }}</button>
                </form>
              @endif
            </div>
          @endforeach
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    @include('student._comments')

    {{-- Bills --}}
    <div class="card mb-4">
      <div class="card-header pb-0"><h6 class="mb-0">{{ __('Monthly fees') }}</h6></div>
      <div class="card-body">
        @forelse ($bills as $b)
          <div class="d-flex justify-content-between align-items-center text-sm py-1 border-bottom">
            <span>{{ \Carbon\Carbon::create((int) $b->month->year, (int) $b->month->month, 1)->translatedFormat('F Y') }}</span>
            <span>RM {{ number_format((float) $b->total, 2) }}
              @if ($b->paid)<span class="tb-pill tb-pill-approved ms-2">{{ __('Paid') }}</span>
                <button type="button" class="btn btn-link text-primary text-xs p-0 m-0 ms-2" data-receipt="{{ route('parent.receipt', $b->id) }}" title="{{ __('Download receipt') }}"><i class="fa-solid fa-file-pdf me-1"></i>{{ __('Receipt') }}</button>
              @elseif ((float) $b->total > 0)<span class="tb-pill tb-pill-rejected ms-2">{{ __('Unpaid') }}</span>@endif
            </span>
          </div>
        @empty
          <p class="text-sm text-secondary mb-0">{{ __('No bills yet.') }}</p>
        @endforelse
      </div>
    </div>

    {{-- Attendance --}}
    <div class="card mb-4">
      <div class="card-header pb-0">
        <h6 class="mb-0">{{ __('Attendance') }}</h6>
        <p class="text-xs text-secondary mb-0">{{ __('Last 2 months') }}</p>
      </div>
      <div class="card-body" style="max-height:420px;overflow-y:auto">
        @forelse ($attendance as $a)
          <div class="d-flex justify-content-between align-items-center text-sm py-1 border-bottom">
            <span>{{ $a['date']->format('D d M') }} · {{ $a['what'] }}</span>
            <span class="badge bg-gradient-{{ $a['color'] }}">{{ $a['label'] }}</span>
          </div>
        @empty
          <p class="text-sm text-secondary mb-0">{{ __('No attendance marked yet.') }}</p>
        @endforelse
      </div>
    </div>
  </div>
</div>
@endif
@endsection

@push('scripts')
<script>
  document.querySelectorAll('[data-receipt]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $.post(btn.dataset.receipt, {_token: '{{ csrf_token() }}'}, function (data) { pdf_generate(data); });
    });
  });

  @include('receipt._pdf_script')
</script>
@endpush
