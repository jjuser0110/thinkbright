@extends('layouts.app')

@section('title', __('My children'))

@section('body')
<x-page-header :title="__('My children')" />
@if (! $child)
  <div class="card"><div class="card-body"><x-empty :message="__('No children are linked to this login yet. Please contact the centre.')" icon="students" /></div></div>
@else
@if ($children->count() > 1)
  <div class="btn-group mb-4 flex-wrap tb-seg" role="group" aria-label="{{ __('Child') }}">
    @foreach ($children as $c)
      <a href="{{ route('parent.home', ['child' => $c->id]) }}" class="btn btn-sm mb-0 {{ $c->id === $child->id ? 'is-on' : '' }}">{{ $c->name }}</a>
    @endforeach
  </div>
@endif

{{-- The timetable is for 1-to-1 and make-up lessons: hidden for a child without any. --}}
@php $showTimetable = $hasOneToOne || $makeups->isNotEmpty() || $week->flatten(1)->isNotEmpty(); @endphp
{{-- Child header: name, the services the child takes (same gradient icons as the Students page) and Apply leave; tabs below show one section at a time. --}}
<div class="card mb-4">
  <div class="card-body p-3 d-flex flex-wrap align-items-center gap-3">
    <x-service-icon service="students" />
    <div class="me-auto">
      <h5 class="mb-0">{{ $child->name }}@if ($child->c_name) <span class="text-secondary">{{ $child->c_name }}</span>@endif</h5>
      <div class="d-flex flex-wrap gap-3 text-sm text-secondary mt-1">
        @foreach ([['daycare', __('Daycare'), $child->daycare], ['one_to_one', __('1-to-1'), $hasOneToOne], ['secondary', __('Secondary'), \App\Models\SecondaryClass::ready() && $child->secondaryEnrolments()->allBranches()->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->exists()], ...collect(\App\Models\Student::foodServices())->map(fn ($n, $k) => [$k, $n, $child->{$k}])->values(), ['transport', __('Transport'), $child->transport]] as [$key, $label, $taken])
          @if ($taken)<span><i class="fa-solid {{ \App\Support\Ui::icon($key) }} tb-yes me-1"></i>{{ $label }}</span>@endif
        @endforeach
      </div>
    </div>
    <a href="#leave" data-tab="leave" class="btn bg-gradient-primary btn-sm mb-0"><i class="fa-solid {{ \App\Support\Ui::icon('leave') }} me-1"></i>{{ __('Apply leave') }}</a>
  </div>
</div>
<nav class="tb-page-tabs" id="child-tabs" aria-label="{{ __('My children') }}">
  @if ($showTimetable)<a href="#timetable" data-tab="timetable"><i class="fa-solid {{ \App\Support\Ui::icon('timetable') }} me-1"></i>{{ __('Timetable') }}</a>@endif
  <a href="#attendance" data-tab="attendance"><i class="fa-solid {{ \App\Support\Ui::icon('attendance') }} me-1"></i>{{ __('Attendance') }}</a>
  <a href="#fees" data-tab="fees"><i class="fa-solid {{ \App\Support\Ui::icon('fees') }} me-1"></i>{{ __('Monthly fees') }}</a>
  <a href="#comments" data-tab="comments"><i class="fa-solid fa-comment me-1"></i>{{ __('Teacher comments') }}</a>
</nav>

@if ($showTimetable)
<div class="card mb-4" data-panel="timetable">
  <div class="card-header pb-0 d-flex justify-content-between align-items-start">
    <h6 class="tb-card-title">{{ __('Weekly timetable') }}</h6>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      @include('one_to_one._week_nav')
      <a href="{{ route('parent.timetable', ['student' => $child->id, 'week' => $weekStart->toDateString()]) }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-print me-1"></i>{{ __('Print') }}</a>
    </div>
  </div>
  <div class="card-body">
    @include('student._timetable')
    @if ($makeups->isNotEmpty())
      <p class="text-xs text-uppercase text-secondary font-weight-bold mt-3 mb-1">{{ __('Make-up / cover lessons') }}</p>
      @foreach ($makeups as $m)
        <div class="text-sm mb-1">{{ $m->makeup_date->format('D d M') }} · {{ $m->timeRange() }} · {{ ($m instanceof \App\Models\SecondaryMakeup ? $m->secondaryClass : $m->oneToOneClass)?->subject }} · {{ $m->teacher?->name }}</div>
      @endforeach
    @endif
  </div>
</div>
@endif

<div>
  <div>
    {{-- Leave --}}
    <div class="card mb-4" data-panel="leave">
      <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Apply leave for :name', ['name' => $child->name]) }}</h6></div>
      <div class="card-body">
        <form method="POST" action="{{ route('parent.leave.store', $child->id) }}">
          @csrf
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label tb-required" for="start_date">{{ __('From') }}</label>
              <input type="date" class="form-control" id="start_date" name="start_date" min="{{ now()->toDateString() }}" value="{{ old('start_date', now()->toDateString()) }}" required>
            </div>
            <div class="col-6">
              <label class="form-label tb-required" for="end_date">{{ __('To') }}</label>
              <input type="date" class="form-control" id="end_date" name="end_date" min="{{ now()->toDateString() }}" value="{{ old('end_date', now()->toDateString()) }}" required>
            </div>
            <div class="col-12">
              <label class="form-label tb-required" for="reason">{{ __('Reason') }}</label>
              <input type="text" class="form-control" id="reason" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="{{ __('e.g. Sick, family trip') }}" required>
            </div>
            @if ($hasBoth)
              <div class="col-12">
                <label class="form-label tb-required" for="covers">{{ __('Leave for') }}</label>
                <select class="form-select" id="covers" name="covers" required>
                  @foreach (\App\Models\StudentLeave::COVERS as $value => $label)
                    <option value="{{ $value }}" @selected(old('covers', 'both') === $value)>{{ __($label) }}</option>
                  @endforeach
                </select>
              </div>
            @endif
          </div>
          <button type="submit" class="btn bg-gradient-primary mt-3 mb-0">{{ __('Apply leave') }}</button>
        </form>

        @if ($leaves->isNotEmpty())
          <hr class="horizontal dark my-3">
          @foreach ($leaves as $l)
            <div class="d-flex justify-content-between align-items-center text-sm mb-2">
              <div>{{ $l->dateRange() }}@if ($l->coversLabel()) <span class="badge bg-light text-dark ms-1">{{ $l->coversLabel() }}</span>@endif<br><span class="text-xs text-secondary">{{ $l->reason }}</span></div>
              @if ($l->start_date->gt(today()))
                <form method="POST" action="{{ route('parent.leave.destroy', $l->id) }}" onsubmit="return confirm(@js(__('Cancel this leave?')))">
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

  <div>
    <div data-panel="comments">@include('student._comments')</div>

    {{-- Bills --}}
    <div class="card mb-4" data-panel="fees">
      <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Monthly fees') }}</h6></div>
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
          <x-empty :message="__('No bills yet.')" icon="fees" class="py-3" />
        @endforelse
      </div>
    </div>

    {{-- Attendance --}}
    <div class="card mb-4" data-panel="attendance">
      <div class="card-header pb-0">
        <h6 class="tb-card-title">{{ __('Attendance') }}</h6>
        <p class="text-xs text-secondary mb-0">{{ __('Last 2 months') }}</p>
      </div>
      <div class="card-body" style="max-height:420px;overflow-y:auto">
        @forelse ($attendance as $a)
          <div class="d-flex justify-content-between align-items-center text-sm py-1 border-bottom">
            <span>{{ $a['date']->format('D d M') }} · {{ $a['what'] }}</span>
            <span class="badge bg-gradient-{{ $a['color'] }}">{{ $a['label'] }}</span>
          </div>
        @empty
          <x-empty :message="__('No attendance marked yet.')" icon="attendance" class="py-3" />
        @endforelse
      </div>
    </div>
  </div>
</div>
@endif
@endsection

@push('scripts')
<script>
  // Tabs: one section at a time; the tab is kept in the address (#fees) and when switching child.
  (function () {
    var panels = document.querySelectorAll('[data-panel]');
    if (!panels.length) return;
    var first = document.querySelector('#child-tabs [data-tab]').dataset.tab;
    function show(name) {
      if (!document.querySelector('[data-panel="' + name + '"]')) name = first;
      panels.forEach(function (p) { p.hidden = p.dataset.panel !== name; });
      document.querySelectorAll('#child-tabs [data-tab]').forEach(function (a) { a.classList.toggle('active', a.dataset.tab === name); });
      document.querySelectorAll('.tb-seg a[href]').forEach(function (a) { a.href = a.href.split('#')[0] + '#' + name; });
      history.replaceState(null, '', '#' + name);
    }
    document.querySelectorAll('[data-tab]').forEach(function (a) {
      a.addEventListener('click', function (e) { e.preventDefault(); show(a.dataset.tab); });
    });
    show(@json($errors->any() ? 'leave' : null) || location.hash.slice(1) || first);

    // Switching child reloads the page: come back to the same scroll spot instead of the top.
    document.querySelectorAll('.tb-seg a[href]').forEach(function (a) {
      a.addEventListener('click', function () { sessionStorage.setItem('parentScroll', String(window.scrollY)); });
    });
    var y = sessionStorage.getItem('parentScroll');
    if (y !== null) {
      sessionStorage.removeItem('parentScroll');
      window.scrollTo(0, parseInt(y, 10) || 0);
    }
  })();

  document.querySelectorAll('[data-receipt]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $.post(btn.dataset.receipt, {_token: '{{ csrf_token() }}'}, function (data) { pdf_generate(data); });
    });
  });

  @include('receipt._pdf_script')
</script>
@endpush
