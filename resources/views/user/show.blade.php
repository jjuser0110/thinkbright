@extends('layouts.app')

@section('title', $user->name)

@php
  $rm = fn ($v) => number_format((float) $v, 2);
  $days = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp

@section('body')
<x-page-header :title="$user->name" :subtitle="__(ucfirst($user->role))">
  @unless ($user->is_active)<x-status value="inactive" :label="__('Inactive')" />@endunless
  <a href="{{ route('user.edit', $user) }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit') }}</a>
</x-page-header>
{{-- Same layout as the student page: details and pay on top, then payslips, leave, classes and teachers handled. --}}
<div class="row g-4">
  <div class="col-xl-7">
    <div class="card mb-4">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Teacher details') }}</h2></div>
      <div class="card-body text-sm">
        <dl class="row mb-0">
          <dt class="col-5">{{ __('Name') }}</dt><dd class="col-7">{{ $user->name }}@if ($user->shortname) <span class="text-secondary">({{ $user->shortname }})</span>@endif</dd>
          <dt class="col-5">{{ __('Username') }}</dt><dd class="col-7">{{ $user->username }}</dd>
          <dt class="col-5">{{ __('Branch') }}</dt><dd class="col-7">{{ $user->branch?->name ?? '-' }}</dd>
          <dt class="col-5">{{ __('Contact') }}</dt><dd class="col-7">@if ($user->contact)<a href="tel:{{ $user->contact }}">{{ $user->contact }}</a>@else - @endif</dd>
          @if ($user->ic)<dt class="col-5">{{ __('IC') }}</dt><dd class="col-7">{{ $user->ic }}</dd>@endif
          @if ($user->join_date)<dt class="col-5">{{ __('Join date') }}</dt><dd class="col-7">{{ $user->join_date->format('d M Y') }}</dd>@endif
          @if ($user->last_day)<dt class="col-5">{{ __('Last day of work') }}</dt><dd class="col-7">{{ $user->last_day->format('d M Y') }}</dd>@endif
          @if ($user->bank_account)<dt class="col-5">{{ __('Bank account no.') }}</dt><dd class="col-7">{{ trim(($user->bank?->name ?? '').' '.$user->bank_account) }}</dd>@endif
          <dt class="col-5">{{ __('Handling teacher') }}</dt><dd class="col-7">{{ $user->handlingTeacher?->name ?? '-' }}@if ($user->handlingTeacher && \App\Support\Statutory::canSet(auth()->user(), $user)) · {{ round(\App\Support\Commission::handlingPercent($user), 2) }}%@endif</dd>
          <dt class="col-5">{{ __('Status') }}</dt><dd class="col-7 mb-0"><x-status :value="$user->is_active ? 'active' : 'inactive'" :label="$user->is_active ? __('Active') : __('Inactive')" /></dd>
        </dl>
      </div>
    </div>
  </div>
  <div class="col-xl-5">
    @if (\App\Support\Statutory::canSet(auth()->user(), $user))
    <div class="card mb-4" id="pay-card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Pay settings') }} <span class="text-secondary text-sm font-weight-normal">· {{ __('Every month (RM)') }}</span></h2></div>
      <div class="card-body text-sm">
        @foreach ([
          'basic_salary' => __('Basic salary'), 'allowances' => __('Allowance'), 'income_tax' => __('Income tax (PCB)'),
        ] as $field => $label)
          <div class="d-flex justify-content-between py-1"><span class="text-secondary">{{ $label }}</span><span>{{ $user->{$field} !== null ? $rm($user->{$field}) : '-' }}</span></div>
        @endforeach
        @foreach (\App\Support\Statutory::rates(\App\Support\Statutory::config($user)) as $name => $pair)
          <div class="d-flex justify-content-between py-1"><span class="text-secondary">{{ __($name) }} ({{ __('employee / employer') }})</span><span>{{ $pair ? implode('  |  ', $pair) : __('Off') }}</span></div>
        @endforeach
      </div>
    </div>
    @endif
    @if ($handled->isNotEmpty())
      <div class="card mb-4" id="handled-card">
        <div class="tb-card-head">
          <h2 class="tb-card-title">{{ __('Teachers handled') }} ({{ $handled->count() }})</h2>
          <a href="{{ route('user.handling', $user) }}" class="tb-link-sm">{{ __('Handling commission') }}</a>
        </div>
        <div class="card-body text-sm">
          @foreach ($handled as $t)
            <p class="mb-1"><a href="{{ route('user.show', $t) }}">{{ $t->name }}</a> · {{ round(\App\Support\Commission::handlingPercent($t), 2) }}%@unless ($t->is_active) <x-status value="inactive" :label="__('Inactive')" />@endunless</p>
          @endforeach
        </div>
      </div>
    @endif
  </div>
</div>
<div class="row g-4">
  <div class="col-12 tb-stack">
    @if (\App\Support\Statutory::canSet(auth()->user(), $user))
    <div class="card mb-4" id="payslips-card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Payslips') }} <span class="text-secondary text-sm font-weight-normal">· {{ __('Last 12 salaries') }}</span></h2></div>
      <div class="card-body p-0 table-responsive">
        <table class="table align-middle tb-list mb-0">
          <thead><tr><th>{{ __('Month') }}</th><th class="text-end">{{ __('Net pay') }} (RM)</th><th>{{ __('Paid on') }}</th><th class="text-end">{{ __('Action') }}</th></tr></thead>
          <tbody>
            @forelse ($salaries as $s)
              @php $ym = sprintf('%04d-%02d', (int) $s->year, (int) $s->month); @endphp
              <tr>
                <td class="text-sm"><a href="{{ route('salary.run', ['month' => $ym]) }}">{{ \Carbon\Carbon::createFromFormat('Y-m-d', $ym.'-01')->format('M Y') }}</a></td>
                <td class="text-sm text-end">{{ $rm($s->net_pay) }}</td>
                <td class="text-sm">@if ($s->isPaid())<span class="text-success">{{ $s->paid_at->format('d M Y') }}</span>@else<x-status tone="warning" :label="__('Not paid')" />@endif</td>
                <td class="text-end"><x-actions><a href="{{ route('salary.edit', $s) }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }} {{ $ym }}"><i class="fas fa-pencil-alt"></i></a></x-actions></td>
              </tr>
            @empty
              <tr><td colspan="4"><x-empty :message="__('No salary yet.')" icon="payroll" class="py-3" /></td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    @endif

    <div class="card mb-4" id="leave-card">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('Leave records') }} <span class="text-secondary text-sm font-weight-normal">· {{ __('last 12 months') }}</span></h2>
        <a href="{{ route('leave.index') }}" class="tb-link-sm">{{ __('All leave') }}</a>
      </div>
      <div class="card-body text-sm">
        <p class="mb-2">{{ __('Annual leave') }}: <strong>{{ $days($user->leaveBalance('annual')) }} / {{ $days($user->leaveEntitlement('annual')) }}</strong>
          <span class="text-secondary mx-1">·</span> {{ __('Sick leave') }}: <strong>{{ $days($user->leaveBalance('sick')) }} / {{ $days($user->leaveEntitlement('sick')) }}</strong></p>
        @forelse ($leaves as $l)
          <p class="mb-1">{{ $l->dateRange() }} · {{ $l->typeLabel() }} · {{ __('Days') }}: {{ $days($l->days) }} <x-status :value="$l->status" />@if ($l->reason) <span class="text-secondary">· {{ $l->reason }}</span>@endif</p>
        @empty
          <x-empty :message="__('No leave in the last 12 months.')" icon="leave" class="py-3" />
        @endforelse
      </div>
    </div>

    <div class="card mb-4" id="classes-card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('1-to-1 classes') }}</h2></div>
      <div class="card-body p-0 table-responsive">
        <table class="table align-middle tb-list mb-0">
          <thead><tr><th>{{ __('Class') }}</th><th>{{ __('Student') }}</th><th>{{ __('Days & time') }}</th><th>{{ __('Period') }}</th></tr></thead>
          <tbody>
            @forelse ($classes as $c)
              @php $ended = ! $c->is_active || ($c->end_date && $c->end_date->lt(today())); $open = in_array($c->id, $canOpen); @endphp
              <tr @class(['text-secondary' => $ended])>
                <td class="text-sm">@if ($open)<a href="{{ route('one_to_one.edit', [$c, 'back' => route('user.show', $user).'#classes-card']) }}">{{ __('1-to-1') }} {{ $c->subject }}</a>@else{{ __('1-to-1') }} {{ $c->subject }}@endif</td>
                <td class="text-sm">@if ($open && $c->student)<a href="{{ route('student.show', $c->student) }}">{{ $c->student->name }}</a>@else{{ $c->student?->name ?? '-' }}@endif</td>
                <td class="text-sm">{{ $c->dayName() }}<br><span class="text-xs">{{ $c->timeRange() }}</span></td>
                <td class="text-sm">{{ $c->start_date?->format('d M Y') }} – {{ $c->end_date?->format('d M Y') ?? __('ongoing') }}@unless ($c->is_active) <x-status value="inactive" :label="__('Inactive')" />@endunless</td>
              </tr>
            @empty
              <tr><td colspan="4"><x-empty :message="__('No 1-to-1 classes.')" icon="one_to_one" class="py-3" /></td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection
