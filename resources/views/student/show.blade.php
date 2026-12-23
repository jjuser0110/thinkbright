@extends('layouts.app')

@section('title', $student->displayName())

@php
  $rm = fn ($v) => number_format((float) $v, 2);
  $statusColor = \App\Models\ClassAttendance::COLORS;
@endphp

@section('body')
<x-page-header :title="$student->name" :subtitle="$student->c_name">
  @unless ($student->is_active)<x-status value="inactive" :label="__('Inactive')" />@endunless
  <a href="{{ route('student.timetable', $student) }}" class="btn btn-sm btn-outline-secondary mb-0"><i class="fa-solid fa-calendar-week me-1"></i>{{ __('Weekly timetable') }}</a>
  <a href="{{ route('student.edit', $student) }}#details" class="btn btn-sm bg-gradient-primary mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit') }}</a>
</x-page-header>
{{-- Same order as the student form: details, parents, daycare services, 1-to-1 classes; then history. --}}
<div class="row g-4">
  <div class="col-xl-7">
    <div class="card mb-4">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('Student details') }}</h2>
        <a href="{{ route('student.edit', $student) }}#details" class="btn btn-link btn-sm text-secondary p-0 mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit') }}</a>
      </div>
      <div class="card-body text-sm">
        <dl class="row mb-0">
          @allbranches<dt class="col-5">{{ __('Branch') }}</dt><dd class="col-7">{{ $student->branch?->name }}</dd>@endallbranches
          <dt class="col-5">{{ __('School') }}</dt><dd class="col-7">{{ $student->school?->name ?? '-' }}</dd>
          <dt class="col-5">{{ __('Level') }} / {{ __('Class') }}</dt><dd class="col-7">{{ $student->levelName() ?? '-' }} · {{ $student->class ?? '-' }}</dd>
          @if ($student->dob)<dt class="col-5">{{ __('Date of birth') }}</dt><dd class="col-7">{{ \Carbon\Carbon::parse($student->dob)->format('d M Y') }}</dd>@endif
          <dt class="col-5">{{ __('Deposit') }}</dt><dd class="col-7">RM {{ $rm($student->deposit) }}</dd>
        </dl>
      </div>
    </div>

    {{-- Parents --}}
    <div class="card mb-4">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('Parents') }}</h2>
        @if (auth()->user()->isAdmin())<a href="{{ route('student.edit', $student) }}#parents" class="btn btn-link btn-sm text-secondary p-0 mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit') }}</a>@endif
      </div>
      <div class="card-body text-sm">
        <dl class="row mb-2">
          <dt class="col-5">{{ $student->parent_relation ?: __('Parent') }}</dt>
          <dd class="col-7">{{ $student->parent_name ?? '-' }}@if ($student->parent_contact)<br><a href="tel:{{ $student->parent_contact }}">{{ $student->parent_contact }}</a>@endif</dd>
          @if ($student->parent_name_2)
            <dt class="col-5">{{ $student->parent_relation_2 ?: __('Parent') }}</dt>
            <dd class="col-7">{{ $student->parent_name_2 }}@if ($student->parent_contact_2)<br><a href="tel:{{ $student->parent_contact_2 }}">{{ $student->parent_contact_2 }}</a>@endif</dd>
          @endif
        </dl>
        <p class="tb-overline mb-2">{{ __('Parent login') }}</p>
        @foreach (session('parent_logins', []) as $login)
          <x-alert type="info" :dismissible="false" class="mb-3">
            {{ $login['name'] }}<br>
            {{ __('Username') }}: <strong>{{ $login['username'] }}</strong>
            @if ($login['password'])<br>{{ __('Password') }}: <strong>{{ $login['password'] }}</strong><br><span class="text-xs">{{ __('Send this to the parent now. It is not shown again.') }}</span>@else<br><span class="text-xs">{{ __('Existing login: this child is now linked to it.') }}</span>@endif
          </x-alert>
        @endforeach
        @php $parents = $student->parents()->get(); @endphp
        @foreach ($parents as $p)
          <div class="d-flex justify-content-between align-items-center mb-2">
            <div>{{ $p->name }}<br><span class="text-xs text-secondary">{{ __('Username') }}: {{ $p->username }} · {{ trans_choice(':count child|:count children', $p->children()->count()) }}</span></div>
            <div class="d-flex gap-1">
              <form method="POST" action="{{ route('parent_account.password', [$student, $p->id]) }}" onsubmit="return confirm('{{ __('Make a new password for this parent?') }}')">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-secondary mb-0" title="{{ __('New password') }}"><i class="fa-solid fa-key"></i></button>
              </form>
              <form method="POST" action="{{ route('parent_account.unlink', [$student, $p->id]) }}" onsubmit="return confirm('{{ __('Remove this child from the parent login?') }}')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger mb-0" title="{{ __('Remove') }}"><i class="fa-solid fa-link-slash"></i></button>
              </form>
            </div>
          </div>
        @endforeach
        @foreach (['1' => [$student->parent_name, $student->parent_contact], '2' => [$student->parent_name_2, $student->parent_contact_2]] as $which => [$name, $phone])
          @continue(! $phone || $parents->contains(fn ($p) => $p->parentPhone() === \App\Models\User::phoneUsername($phone)))
          <form method="POST" action="{{ route('parent_account.store', $student) }}" class="mb-1">
            @csrf
            <input type="hidden" name="which" value="{{ $which }}">
            <button type="submit" class="btn btn-sm bg-gradient-primary mb-0"><i class="fa-solid fa-user-plus me-1"></i>{{ __('Create login for :name', ['name' => $name ?: $phone]) }}</button>
          </form>
        @endforeach
        @if ($parents->isEmpty() && ! $student->parent_contact && ! $student->parent_contact_2)
          <p class="text-secondary mb-0">{{ __('Add a parent phone number first.') }}</p>
        @endif
      </div>
    </div>

  </div>
  <div class="col-xl-5">
    {{-- Daycare services --}}
    <div class="card mb-4">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('Daycare services') }} &amp; {{ __('monthly fees') }}</h2>
        @if (auth()->user()->isAdmin())<a href="{{ route('student.edit', $student) }}#services" class="btn btn-link btn-sm text-secondary p-0 mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit') }}</a>@endif
      </div>
      <div class="card-body text-sm">
        @php
          $lines = [
            ['daycare', __('Daycare'), $student->daycare, $charges['daycare']],
            ...collect(\App\Models\Student::foodServices())->map(fn ($n, $k) => [$k, $n, $student->{$k}, $charges[$k]])->values(),
            ['transport', __('Transport'), $student->transport, $charges['transport']],
            ['one_to_one', __('1-to-1 classes'), $charges['one_to_one'] > 0, $charges['one_to_one']],
            ...($secondary !== null ? [['secondary', __('Secondary classes'), $charges['secondary'] > 0, $charges['secondary']]] : []),
          ];
        @endphp
        {{-- Same service icons and green / grey as the Students list. --}}
        @foreach ($lines as [$key, $label, $taken, $amount])
          <div class="d-flex justify-content-between align-items-center py-1 {{ $taken ? '' : 'text-secondary' }}">
            <span><i class="fa-solid {{ \App\Support\Ui::icon($key) }} {{ $taken ? 'tb-yes' : 'tb-no' }} me-2" style="width:1.1em;text-align:center" title="{{ $taken ? __('on') : __('off') }}"></i>{{ $label }}</span><span>{{ $taken ? 'RM '.$rm($amount) : '-' }}</span>
          </div>
        @endforeach
        <div class="d-flex justify-content-between border-top pt-2 mt-1 font-weight-bold">
          <span>{{ __('Total') }}</span><span>RM {{ $rm($charges['total']) }}</span>
        </div>
      </div>
    </div>

    @if ($transfers->isNotEmpty())
      <div class="card">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Branch history') }}</h2></div>
        <div class="card-body text-sm">
          @foreach ($transfers as $t)
            <p class="mb-1">{{ $t->created_at->format('d M Y') }}: {{ $t->fromBranch?->name ?? '-' }} → {{ $t->toBranch?->name }}@if ($t->note) <span class="text-secondary">({{ $t->note }})</span>@endif</p>
          @endforeach
        </div>
      </div>
    @endif
  </div>
</div>
<div class="row g-4">
  <div class="col-12 tb-stack">
    {{-- Classes --}}
    <div class="card mb-4" id="one-to-one-card">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('1-to-1 classes') }}</h2>
        @if (auth()->user()->isAdmin())
          <div class="d-flex gap-2">
            <a href="{{ route('one_to_one.create', ['student_id' => $student->id, 'back' => route('student.show', $student).'#one-to-one-card']) }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add 1-to-1 class') }}</a>
            <a href="{{ route('student.edit', $student) }}#one-to-one" class="btn btn-sm btn-outline-primary mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Change classes') }}</a>
          </div>
        @endif
      </div>
      <div class="card-body p-0 table-responsive">
        <table class="table align-middle tb-list mb-0">
          <thead>
            <tr><th>{{ __('Class') }}</th><th>{{ __('Days & time') }}</th><th>{{ __('Teacher') }}</th><th class="text-end">{{ __('Fee / month') }}</th>@if (auth()->user()->isAdmin())<th class="text-end">{{ __('Teacher commission') }}</th>@endif<th>{{ __('Period') }}</th></tr>
          </thead>
          <tbody>
            @foreach ($oneToOne as $c)
              @php $ended = ! $c->is_active || ($c->end_date && $c->end_date->lt(today())); @endphp
              <tr @class(['text-secondary' => $ended])>
                <td class="text-sm"><i class="fa-solid fa-user text-xs me-1"></i>@if (auth()->user()->isAdmin())<a href="{{ route('one_to_one.edit', [$c, 'back' => route('student.show', $student).'#one-to-one-card']) }}">{{ __('1-to-1') }} {{ $c->subject }}</a>@else{{ __('1-to-1') }} {{ $c->subject }}@endif</td>
                <td class="text-sm">{{ $c->dayName() }}<br><span class="text-xs">{{ $c->timeRange() }}</span></td>
                <td class="text-sm">{{ $c->teacher?->name ?? '-' }}</td>
                <td class="text-sm text-end">{{ $rm($c->monthly_fee) }}</td>
                @if (auth()->user()->isAdmin())<td class="text-sm text-end">{{ rtrim(rtrim(number_format((float) $c->commission_percent, 2), '0'), '.') }}% <span class="text-xs text-secondary">(RM {{ $rm((float) $c->monthly_fee * (float) $c->commission_percent / 100) }})</span></td>@endif
                <td class="text-sm">{{ $c->start_date?->format('d M Y') }} – {{ $c->end_date?->format('d M Y') ?? __('ongoing') }}@unless ($c->is_active) <x-status value="inactive" :label="__('Inactive')" />@endunless</td>
              </tr>
            @endforeach
            @if ($oneToOne->isEmpty())
              <tr><td colspan="6"><x-empty :message="__('Not in any class.')" icon="one_to_one" class="py-3" /></td></tr>
            @endif
          </tbody>
          @php $running = $oneToOne->filter(fn ($c) => $c->is_active && (! $c->end_date || $c->end_date->gte(today()))); @endphp
          @if ($running->isNotEmpty())
            <tfoot><tr class="font-weight-bold">
              <td colspan="3" class="text-sm">{{ __('Total for running classes') }} ({{ $running->count() }})</td>
              <td class="text-sm text-end">{{ $rm($running->sum(fn ($c) => (float) $c->monthly_fee)) }}</td>
              @if (auth()->user()->isAdmin())<td class="text-sm text-end">RM {{ $rm($running->sum(fn ($c) => (float) $c->monthly_fee * (float) $c->commission_percent / 100)) }}</td>@endif
              <td></td>
            </tr></tfoot>
          @endif
        </table>
      </div>
    </div>

    @if ($secondary !== null && ($secondary->isNotEmpty() || auth()->user()->isAdmin()))
      <div class="card mb-4" id="secondary-card">
        <div class="tb-card-head">
          <h2 class="tb-card-title">{{ __('Secondary classes') }}</h2>
          @if (auth()->user()->isAdmin())<a href="{{ route('student.edit', $student) }}#secondary" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Join a class') }}</a>@endif
        </div>
        <div class="card-body p-0 table-responsive">
          <table class="table align-middle mb-0">
            <thead><tr><th>{{ __('Class') }}</th><th>{{ __('Days & time') }}</th><th>{{ __('Teacher') }}</th><th class="text-end">{{ __('Fee / month') }}</th><th>{{ __('Period') }}</th></tr></thead>
            <tbody>
              @forelse ($secondary as $e)
                @php $c = $e->secondaryClass; $ended = $e->end_date && $e->end_date->lt(today()); @endphp
                <tr class="{{ $ended ? 'text-secondary' : '' }}">
                  <td class="text-sm"><i class="fa-solid fa-people-group text-xs me-1"></i>@if (auth()->user()->isAdmin())<a href="{{ route('secondary.show', $c) }}">{{ $c->subject }}</a>@else{{ $c->subject }}@endif <span class="text-xs text-secondary">· {{ $c->levelName() }}</span></td>
                  <td class="text-sm">{{ $c->dayName() }} {{ $c->timeRange() }}</td>
                  <td class="text-sm">{{ $c->teacher?->name }}</td>
                  <td class="text-sm text-end">RM {{ $rm((float) $c->monthly_fee) }}</td>
                  <td class="text-sm">{{ $e->start_date->format('d M Y') }} – {{ $e->end_date?->format('d M Y') ?? __('ongoing') }}</td>
                </tr>
              @empty
                <tr><td colspan="5" class="text-sm text-secondary text-center py-3">{{ __('Not in any secondary class.') }}</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    @endif

    @if ($results)
      <div class="card mb-4" id="results-card">
        <div class="tb-card-head">
          <h2 class="tb-card-title">{{ __('Student results') }}</h2>
          <a href="{{ route('student_result.create', $student) }}" class="btn btn-sm btn-primary mb-0"><i class="fa-solid fa-plus me-1"></i>{{ __('Add result') }}</a>
        </div>
        <div class="card-body p-0">@include('student_result._table')</div>
      </div>
    @endif

    @include('student._comments')

    {{-- Attendance --}}
    <div class="card mb-4">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('Attendance') }} <span class="text-secondary text-sm font-weight-normal">· {{ __('since :date', ['date' => $since->format('d M Y')]) }}</span></h2>
        @if ($attendanceRate !== null)
          <h5 class="mb-0 {{ $attendanceRate < 80 ? 'text-danger' : 'text-success' }}">{{ $attendanceRate }}%</h5>
        @endif
      </div>
      <div class="card-body">
        @if ($attendanceRate === null)
          <x-empty :message="__('No attendance marked yet.')" icon="attendance" class="py-3" />
        @else
          <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach (\App\Models\ClassAttendance::STATUSES as $value => $label)
              <span class="badge bg-{{ $statusColor[$value] }}">{{ __($label) }} {{ $attendanceCounts[$value] ?? 0 }}</span>
            @endforeach
          </div>
          @if ($missed->isNotEmpty())
            <p class="tb-overline mb-1">{{ __('Recent absences') }}</p>
            @foreach ($missed as $a)
              <p class="text-sm mb-1">
                {{ $a->date->format('d M Y') }} · {{ $a->attendable ? \App\Support\ClassSessions::title($a->attendable) : '-' }}
                <span class="badge bg-{{ $statusColor[$a->status] }} ms-1">{{ __(\App\Models\ClassAttendance::STATUSES[$a->status]) }}</span>
                @if ($a->note)<span class="text-secondary">· {{ $a->note }}</span>@endif
              </p>
            @endforeach
          @endif
        @endif
      </div>
    </div>

    {{-- Leave the parents applied for in the parent portal (last 12 months), read-only. --}}
    <div class="card mb-4" id="parent-leave-card">
      <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Leave from parents') }}</h2></div>
      <div class="card-body text-sm">
        @forelse ($leaves as $l)
          <p class="mb-1">
            {{ $l->dateRange() }}
            @if ($l->coversLabel())<span class="badge bg-secondary ms-1">{{ $l->coversLabel() }}</span>@endif
            · {{ $l->reason }}
            <span class="text-xs text-secondary">· {{ __('Applied by') }} {{ $l->appliedBy?->name ?? '-' }}</span>
          </p>
        @empty
          <x-empty :message="__('No leave from parents.')" icon="fa-calendar-xmark" class="py-3" />
        @endforelse
      </div>
    </div>

    {{-- Bills --}}
    <div class="card">
      <div class="tb-card-head">
        <h2 class="tb-card-title">{{ __('Bills') }}</h2>
        @if ($unpaid > 0)
          <span class="text-danger font-weight-bold">{{ __('Unpaid') }}: RM {{ $rm($unpaid) }}</span>
        @elseif ($bills->isNotEmpty())
          <span class="text-success text-sm"><i class="fa-solid fa-check me-1"></i>{{ __('All paid') }}</span>
        @endif
      </div>
      <div class="card-body p-0 table-responsive">
        <table class="table align-middle tb-list mb-0" id="bills-table">
          <thead>
            <tr>
              <th>{{ __('Month') }}</th>
              @allbranches<th>{{ __('Branch') }}</th>@endallbranches
              <th class="text-end">{{ __('Total') }}</th>
              <th>{{ __('Paid on') }}</th>
              <th>{{ __('Receipt') }}</th>
              <th class="no-sort text-end">{{ __('Action') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($bills as $b)
              <tr>
                <td class="text-sm" data-order="{{ $b->month?->year }}{{ $b->month?->month }}">{{ $b->month?->month }}/{{ $b->month?->year }}</td>
                @allbranches<td class="text-sm">{{ $b->branch?->name }}</td>@endallbranches
                <td class="text-sm text-end">{{ $rm($b->total) }}</td>
                <td class="text-sm">
                  @if ($b->paid)
                    <span class="text-success">{{ \Carbon\Carbon::parse($b->paid)->format('d M Y') }}</span>
                  @elseif ($b->total > 0)
                    <x-status tone="warning" :label="__('Not paid')" />
                  @else - @endif
                </td>
                <td class="text-sm">{{ $b->receipt_no ?? '-' }}</td>
                <td class="text-end">@if ($b->month)<x-actions><a href="{{ route('account_month.edit', $b->month) }}" title="{{ __('Open month') }}" aria-label="{{ __('Open month') }}"><i class="fa-solid fa-arrow-up-right-from-square"></i></a></x-actions>@endif</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#bills-table', 'options' => ['order' => [[0, 'desc']], 'pageLength' => 12, 'searching' => false, 'language' => ['emptyTable' => __('No bills yet.')]]])
@endsection
