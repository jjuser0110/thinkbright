@extends('layouts.app')

@section('title', __('Leave Applications'))

@section('body')
<x-page-header :title="__('Leave Applications')" :subtitle="__('Approve or reject teachers\' leave. Approved leave moves their 1-to-1 lessons to the make-up list.')" />
<div class="card">
  <div class="card-header pb-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <h6 class="tb-card-title">{{ __('Leave Applications') }}</h6>
    <div class="btn-group flex-wrap" role="group" aria-label="{{ __('Status') }}">
      @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'all' => 'All'] as $key => $label)
        <a href="{{ route('leave.index', ['status' => $key]) }}" class="btn btn-sm mb-0 {{ $status === $key ? 'bg-gradient-primary text-white' : 'btn-outline-secondary' }}">
          {{ __($label) }}@if ($key !== 'all' && ($counts[$key] ?? 0)) ({{ $counts[$key] }})@endif
        </a>
      @endforeach
    </div>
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
            <th style="min-width:230px"></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($applications as $a)
            <tr>
              <td class="text-sm">{{ $a->user->name }}</td>
              <td class="text-sm">{{ $a->typeLabel() }}</td>
              <td class="text-sm text-nowrap">{{ $a->dateRange() }}
                @if (in_array($a->status, ['pending', 'approved'], true))
                  {{-- 1-to-1 lessons this teacher has on those days: they go to the make-up list once approved. --}}
                  @php $hit = \App\Models\MakeupLesson::lessonsDuring($a->user_id, $a->start_date, $a->end_date); @endphp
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
                    <button type="submit" formaction="{{ route('leave.approve', $a) }}" class="btn btn-sm bg-gradient-success mb-0" title="{{ __('Approve') }}"><i class="fa-solid fa-check"></i></button>
                    <button type="submit" formaction="{{ route('leave.reject', $a) }}" class="btn btn-sm bg-gradient-danger mb-0" title="{{ __('Reject') }}"><i class="fa-solid fa-xmark"></i></button>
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
