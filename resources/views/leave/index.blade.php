@extends('layouts.app')

@section('title', __('Leave Applications'))

@section('body')
<x-page-header :title="__('Leave Applications')" :subtitle="__('Approve or reject teachers\' leave. Approved leave moves their 1-to-1 lessons to the make-up list.')" />

{{-- Counts per status (already loaded for the tabs); a card opens that list. --}}
<div class="tb-stats mb-4">
  @foreach ([
    'pending' => ['fa-hourglass-half', __('Pending approval')],
    'approved' => ['fa-circle-check', __('Approved')],
    'rejected' => ['fa-circle-xmark', __('Rejected')],
    'cancelled' => ['fa-ban', __('Cancelled')],
  ] as $key => [$icon, $label])
    <x-stat-card :icon="$icon" :label="$label" :value="$counts[$key] ?? 0" :href="route('leave.index', ['status' => $key])" :active="$status === $key" />
  @endforeach
</div>

<nav class="tb-tabs" aria-label="{{ __('Status') }}">
  @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'all' => 'All'] as $key => $label)
    <a href="{{ route('leave.index', ['status' => $key]) }}" class="{{ $status === $key ? 'active' : '' }}" @if ($status === $key) aria-current="page" @endif>
      {{ __($label) }}@if ($key !== 'all' && ($counts[$key] ?? 0)) <span class="tb-tab-count">{{ $counts[$key] }}</span>@endif
    </a>
  @endforeach
</nav>

<x-filter-row table="#leave-table" :placeholder="__('Search teacher or reason...')" />

<div class="card">
  <div class="tb-card-head">
    <h2 class="tb-card-title">{{ __('Leave Applications') }}</h2>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="leave-table" class="table table-striped align-middle tb-list mb-0">
        <thead>
          <tr>
            <th>{{ __('Teacher') }}</th>
            <th>{{ __('Type') }}</th>
            <th>{{ __('Dates') }}</th>
            <th class="text-center">{{ __('Days') }}</th>
            <th class="text-center">{{ __('Balance') }}</th>
            <th>{{ __('Reason') }}</th>
            <th>{{ __('Status') }}</th>
            <th class="text-end" style="min-width:320px">{{ __('Action') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($applications as $a)
            <tr>
              <td><span class="tb-cell-title">{{ $a->user->name }}</span></td>
              <td><span class="tb-status tb-status-{{ ['annual' => 'info', 'sick' => 'warning'][$a->type] ?? 'neutral' }}">{{ $a->typeLabel() }}</span></td>
              <td class="text-sm text-nowrap">{{ $a->dateRange() }}
                @if (in_array($a->status, ['pending', 'approved'], true))
                  {{-- 1-to-1 lessons this teacher has on those days: they go to the make-up list once approved. --}}
                  @php $hit = $a->oneToOneLessons(); @endphp
                  @if ($hit)
                    <details class="mt-1">
                      <summary class="text-xs text-warning">{{ trans_choice(':count 1-to-1 lesson affected|:count 1-to-1 lessons affected', count($hit)) }}</summary>
                      <ul class="text-xs ps-3 mb-0" style="white-space:normal">
                        @foreach ($hit as $l)
                          <li>{{ $l['date']->format('D d M') }} {{ $l['class']->timeRange() }} · {{ $l['class']->subject }} · {{ $l['class']->student?->name }}</li>
                        @endforeach
                      </ul>
                      <span class="text-xs text-secondary">{{ $a->status === 'approved' ? __('These are in the make-up list.') : __('Once approved, these go to the make-up list.') }}</span>
                    </details>
                  @else
                    <br><span class="text-xs text-secondary">{{ __('No 1-to-1 lessons on these days.') }}</span>
                  @endif
                  @php $booked = $a->status === 'pending' ? $a->bookedMakeups()->count() : 0; @endphp
                  @if ($booked)<br><span class="text-xs text-warning">{{ __(':n make-up or cover lesson(s) booked with this teacher', ['n' => $booked]) }}</span>@endif
                @endif
              </td>
              <td class="text-sm text-center">{{ rtrim(rtrim((string) $a->days, '0'), '.') }}</td>
              <td class="text-sm text-center" title="{{ __('Days left this year before this application') }}">
                {{ rtrim(rtrim(number_format($a->user->leaveBalance($a->type, $a->start_date->year), 1), '0'), '.') }} / {{ (int) $a->user->leaveEntitlement($a->type) }}
              </td>
              <td class="text-sm" style="max-width:220px;white-space:normal">{{ $a->reason }}
                @if ($a->mc_path)<br><a href="{{ route('my_leave.mc', $a) }}" target="_blank" class="text-xs"><i class="fa-solid fa-file-medical me-1"></i>{{ __('View MC') }}</a>
                @elseif ($a->type === 'sick')<br><span class="text-xs text-warning">{{ __('No MC yet') }}</span>@endif
              </td>
              <td class="text-sm">
                <span class="tb-pill tb-pill-{{ $a->status }}">{{ __(ucfirst($a->status)) }}</span>
                @if ($a->approver)<br><span class="text-xs text-secondary">{{ $a->approver->name }}, {{ $a->approved_at?->format('d M') }}</span>@endif
                @if ($a->admin_remarks)<br><span class="text-xs text-secondary">{{ $a->admin_remarks }}</span>@endif
              </td>
              <td>
                @if ($a->status === 'pending')
                  <form method="POST" class="d-flex gap-1 align-items-center">
                    @csrf
                    <input type="text" name="admin_remarks" class="form-control form-control-sm" placeholder="{{ __('Remark (optional)') }}" aria-label="{{ __('Remark') }}">
                    <button type="submit" formaction="{{ route('leave.approve', $a) }}" class="btn btn-sm btn-primary mb-0 text-nowrap" title="{{ __('Approve') }}"><i class="fa-solid fa-check me-1"></i>{{ __('Approve') }}</button>
                    <button type="submit" formaction="{{ route('leave.reject', $a) }}" class="btn btn-sm btn-outline-danger mb-0 text-nowrap" title="{{ __('Reject') }}"><i class="fa-solid fa-xmark me-1"></i>{{ __('Reject') }}</button>
                  </form>
                @elseif ($a->status === 'approved')
                  <form method="POST" action="{{ route('leave.cancel', $a) }}" class="d-flex gap-1 align-items-center" data-confirm="{{ __('Cancel this approved leave? The days go back to the teacher.') }}">
                    @csrf
                    <input type="text" name="admin_remarks" class="form-control form-control-sm" placeholder="{{ __('Remark (optional)') }}" aria-label="{{ __('Remark') }}">
                    <button type="submit" class="btn btn-sm btn-outline-danger mb-0 text-nowrap"><i class="fa-solid fa-rotate-left me-1"></i>{{ __('Cancel leave') }}</button>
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
@include('layouts.partials.datatables', ['table' => '#leave-table', 'options' => ['order' => [], 'columnDefs' => [['orderable' => false, 'targets' => -1]], 'language' => ['emptyTable' => __('No applications.')]]])
@endsection
