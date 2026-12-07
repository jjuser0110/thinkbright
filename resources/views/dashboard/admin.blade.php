@extends('layouts.app')

@section('title', __('Dashboard'))

@section('body')
<div class="row g-3 mb-4">
  @foreach ($stats as [$icon, $label, $value, $link])
    <div class="col-6 col-md-4 col-xl-2">
      <a href="{{ $link }}" class="card h-100 text-decoration-none">
        <div class="card-body p-3">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <p class="text-xs mb-0 text-secondary text-uppercase font-weight-bold">{{ $label }}</p>
              <h4 class="font-weight-bolder mb-0">{{ $value }}</h4>
            </div>
            <div class="icon icon-shape icon-sm bg-gradient-primary shadow text-center border-radius-md d-flex align-items-center justify-content-center">
              <i class="fa-solid {{ $icon }} text-white"></i>
            </div>
          </div>
        </div>
      </a>
    </div>
  @endforeach
</div>

@if ($money)
<div class="card mb-4">
  <div class="card-header pb-0 d-flex justify-content-between align-items-center">
    <h6 class="mb-0">{{ __('Money this month') }} <span class="text-sm text-secondary font-weight-normal">· {{ now()->format('F Y') }}</span></h6>
    <a href="{{ route('branch.performance') }}" class="text-sm">{{ __('Branch Performance') }}</a>
  </div>
  <div class="card-body pt-3">
    <div class="row g-3">
      @foreach ([
        [__('Collected'), $money['income'], 'text-success', __('Bills marked paid')],
        [__('Expenses'), $money['expenses'] + $money['food'], '', __('Payments and food')],
        [__('Salaries'), $money['salary'], '', __('Payslips this month')],
        [__('Income − expenses'), $money['net'], $money['net'] < 0 ? 'text-danger' : 'text-success', __('Collected − expenses − salaries')],
        [__('Outstanding'), $money['outstanding'], 'text-danger', __('All unpaid bills so far')],
      ] as [$label, $amount, $color, $hint])
        <div class="col-6 col-md">
          <div class="border rounded-3 p-3 h-100">
            <p class="text-xs mb-1 text-secondary text-uppercase font-weight-bold">{{ $label }}</p>
            <h5 class="mb-0 {{ $color }}">RM {{ number_format($amount, 2) }}</h5>
            <p class="text-xs text-secondary mb-0">{{ $hint }}</p>
          </div>
        </div>
      @endforeach
    </div>
  </div>
</div>

@endif
<div class="row g-4 mb-4">
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="mb-0">{{ __('Billing') }} @if ($billing)<span class="text-sm text-secondary font-weight-normal">· {{ $billing['label'] }}</span>@endif</h6>
        @if ($billing)<a href="{{ $billing['link'] }}" class="text-sm">{{ __('Open') }}</a>@endif
      </div>
      <div class="card-body">
        @if ($billing)
          @php $pct = $billing['billed'] > 0 ? round($billing['paid'] / $billing['billed'] * 100) : 0; @endphp
          <div class="d-flex justify-content-between text-sm"><span>{{ __('Billed') }}</span><strong>RM {{ number_format($billing['billed'], 2) }}</strong></div>
          <div class="d-flex justify-content-between text-sm"><span>{{ __('Paid') }}</span><strong class="text-success">RM {{ number_format($billing['paid'], 2) }}</strong></div>
          <div class="d-flex justify-content-between text-sm"><span>{{ __('Outstanding') }}</span><strong class="text-danger">RM {{ number_format($billing['billed'] - $billing['paid'], 2) }}</strong></div>
          <div class="progress mt-3" style="height:8px"><div class="progress-bar bg-gradient-success" style="width: {{ $pct }}%"></div></div>
          <p class="text-xs text-secondary mt-2 mb-0">{{ __(':pct% collected · :count unpaid bill(s)', ['pct' => $pct, 'count' => $billing['unpaid_count']]) }}</p>
        @else
          <p class="text-sm text-secondary mb-0">{{ __('No billing month yet.') }}</p>
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="mb-0">{{ __('Leave & make-up') }}</h6>
        <a href="{{ route('leave.index') }}" class="text-sm">{{ __('View all') }}</a>
      </div>
      <div class="card-body" style="max-height:340px;overflow-y:auto">
        <p class="text-xs text-uppercase text-secondary font-weight-bold mb-1">{{ __('Waiting for approval') }}</p>
        @forelse ($pendingLeave as $l)
          <div class="d-flex justify-content-between align-items-start text-sm mb-2 gap-2">
            <div>
              <strong>{{ $l->user->name }}</strong> · {{ $l->typeLabel() }}<br>
              <span class="text-xs text-secondary">{{ $l->dateRange() }} ({{ rtrim(rtrim((string) $l->days, '0'), '.') }} {{ __('day(s)') }})</span>
              <br><span class="text-xs {{ $l->lessonCount ? 'text-warning' : 'text-secondary' }}">{{ __(':n 1-to-1 lesson(s) affected', ['n' => $l->lessonCount]) }}</span>
              @if ($l->mc_path) · <a href="{{ route('my_leave.mc', $l) }}" target="_blank" class="text-xs">{{ __('View MC') }}</a>@endif
            </div>
            <form method="POST" class="d-flex gap-1 flex-shrink-0">
              @csrf
              <button type="submit" formaction="{{ route('leave.approve', $l) }}" class="btn btn-sm bg-gradient-success mb-0 py-1 px-2" title="{{ __('Approve') }}"><i class="fa-solid fa-check"></i></button>
              <button type="submit" formaction="{{ route('leave.reject', $l) }}" class="btn btn-sm bg-gradient-danger mb-0 py-1 px-2" title="{{ __('Reject') }}"><i class="fa-solid fa-xmark"></i></button>
            </form>
          </div>
        @empty
          <p class="text-sm text-secondary mb-2">{{ __('No pending applications.') }}</p>
        @endforelse

        @if ($onLeaveToday->isNotEmpty())
          <hr class="horizontal dark my-2">
          <p class="text-xs text-uppercase text-secondary font-weight-bold mb-1">{{ __('On leave today') }}</p>
          @foreach ($onLeaveToday as $l)
            <div class="mb-2">
              <span class="badge bg-gradient-info">{{ $l->user->name }}</span>
              @forelse ($leaveLessons[$l->user_id] ?? [] as $row)
                @php $c = $row['class']; $m = $row['makeup']; @endphp
                <div class="d-flex justify-content-between align-items-center text-sm mt-1 gap-2">
                  <span>{{ substr($c->start_time, 0, 5) }} {{ $c->student?->name }} <span class="text-xs text-secondary">({{ $c->subject }})</span></span>
                  @if ($m && $m->status !== 'waiting')
                    <a href="{{ route('makeup.edit', $m) }}" class="tb-pill tb-pill-mu-{{ $m->status }} text-nowrap">
                      {{ $m->plan === 'none' ? __('Cancelled') : ($m->plan === 'cover' ? __('Cover').': ' : __('Make-up').': '.$m->makeup_date->format('d M').' ').$m->teacher?->name }}
                    </a>
                  @elseif ($m)
                    <a href="{{ route('makeup.edit', $m) }}" class="btn btn-sm bg-gradient-primary mb-0 py-1 px-2">{{ __('Arrange') }}</a>
                  @endif
                </div>
              @empty
                <span class="text-xs text-secondary ms-1">{{ __('No 1-to-1 lessons today') }}</span>
              @endforelse
            </div>
          @endforeach
        @endif

        @if ($studentLeaves->isNotEmpty())
          <hr class="horizontal dark my-2">
          <p class="text-xs text-uppercase text-secondary font-weight-bold mb-1">{{ __('Student leave (from parents)') }}</p>
          @foreach ($studentLeaves as $sl)
            <div class="text-sm mb-1">
              <a href="{{ route('student.show', $sl->student_id) }}">{{ $sl->student?->name }}</a> · {{ $sl->dateRange() }}
              <br><span class="text-xs text-secondary">{{ $sl->reason }}</span>
            </div>
          @endforeach
        @endif

        @if ($waitingMakeups)
          <hr class="horizontal dark my-2">
          <a href="{{ route('makeup.index') }}" class="text-sm">{{ __(':n lesson(s) waiting for make-up', ['n' => $waitingMakeups]) }} →</a>
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header pb-0 d-flex justify-content-between align-items-center">
        <h6 class="mb-0">{{ __('Upcoming 1-to-1 classes') }}</h6>
        <a href="{{ route('one_to_one.index') }}" class="text-sm">{{ __('All classes') }}</a>
      </div>
      <div class="card-body" style="max-height:340px;overflow-y:auto">
        @include('my_classes._upcoming', ['sessions' => $sessions, 'showTeacher' => true])
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    @include('dashboard._today_timetable')
  </div>
</div>
@endsection
