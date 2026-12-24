@extends('layouts.app')

@section('title', __('Activity Log'))

@php
  $show = function ($v) {
      if ($v === null || $v === '') return '—';
      if (is_bool($v)) return $v ? 'true' : 'false';
      return is_scalar($v) ? (string) $v : json_encode($v);
  };
  $pageUrl = fn ($p) => request()->fullUrlWithQuery(['page' => $p]);
@endphp

@push('styles')
<style>
  .tb-log td, .tb-log th { padding: .45rem .6rem !important; font-size: .8rem !important; vertical-align: top; }
  .tb-log .tb-changes { margin: 0; padding: 0; list-style: none; }
  .tb-log .tb-changes li { white-space: normal; word-break: break-word; }
  .tb-log .tb-old { color: #b02a37; text-decoration: line-through; }
  .tb-log .tb-new { color: #146c43; }
</style>
@endpush

@section('body')
<x-page-header :subtitle="__('Who changed what, and when.')" :title="__('Activity Log')" />
<div class="card mb-4">
  <div class="card-body py-3">
    <form method="GET" action="{{ route('activity_log.index') }}" class="row g-3 align-items-end">
      <div class="col-md-2">
        <label class="form-label" for="user">{{ __('Who') }}</label>
        <select class="form-select" id="user" name="user">
          <option value="">{{ __('Everyone') }}</option>
          @foreach ($users as $u)
            <option value="{{ $u->id }}" @selected(($filters['user'] ?? null) == $u->id)>{{ $u->name }} ({{ $u->role }})</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label" for="role">{{ __('Role') }}</label>
        <select class="form-select" id="role" name="role">
          <option value="">{{ __('All') }}</option>
          @foreach (['superadmin', 'admin', 'teacher', 'parent'] as $r)
            <option value="{{ $r }}" @selected(($filters['role'] ?? null) === $r)>{{ __(ucfirst($r)) }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label" for="branch">{{ __('Branch') }}</label>
        <select class="form-select" id="branch" name="branch">
          <option value="">{{ __('All branches') }}</option>
          @foreach ($branches as $b)
            <option value="{{ $b->id }}" @selected(($filters['branch'] ?? null) == $b->id)>{{ $b->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label" for="action">{{ __('Action') }}</label>
        <select class="form-select" id="action" name="action">
          <option value="">{{ __('All') }}</option>
          @foreach (\App\Models\ActivityLog::ACTIONS as $key => $label)
            <option value="{{ $key }}" @selected(($filters['action'] ?? null) === $key)>{{ __($label) }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label" for="type">{{ __('Record type') }}</label>
        <select class="form-select" id="type" name="type">
          <option value="">{{ __('All') }}</option>
          @foreach ($types as $t)
            <option value="{{ $t }}" @selected(($filters['type'] ?? null) === $t)>{{ __(\App\Models\ActivityLog::typeName($t)) }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label" for="record">{{ __('Record ID') }}</label>
        <input type="number" class="form-control" id="record" name="record" value="{{ $filters['record'] ?? '' }}">
      </div>
      <div class="col-md-2">
        <label class="form-label" for="from">{{ __('From') }}</label>
        <input type="date" class="form-control" id="from" name="from" value="{{ $filters['from'] ?? '' }}">
      </div>
      <div class="col-md-2">
        <label class="form-label" for="to">{{ __('To') }}</label>
        <input type="date" class="form-control" id="to" name="to" value="{{ $filters['to'] ?? '' }}">
      </div>
      <div class="col-md-2">
        <button type="submit" class="btn bg-gradient-primary mb-0">{{ __('Filter') }}</button>
        <a href="{{ route('activity_log.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Clear') }}</a>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0 tb-log">
        <thead>
          <tr>
            <th>{{ __('Date & time') }}</th>
            <th>{{ __('Who') }}</th>
            <th>{{ __('Branch') }}</th>
            <th>{{ __('Action') }}</th>
            <th>{{ __('Record') }}</th>
            <th>{{ __('What changed') }}</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($logs as $log)
            <tr>
              <td class="text-nowrap">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
              <td>{{ $log->user?->name ?? __('(deleted user)') }}<br><small class="text-muted">{{ $log->user_role }}</small></td>
              <td>{{ $log->branch?->name ?? '—' }}</td>
              <td>{{ __(\App\Models\ActivityLog::ACTIONS[$log->action] ?? $log->action) }}</td>
              <td>{{ __($log->subjectName()) }} #{{ $log->subject_id }}@if ($log->subject_label)<br><small class="text-muted">{{ $log->subject_label }}</small>@endif</td>
              <td>
                <ul class="tb-changes">
                  @foreach ($log->changes ?? [] as $field => [$old, $new])
                    <li><b title="{{ $field }}">{{ \App\Models\ActivityLog::fieldName((string) $field) }}</b>:
                      @if ($log->action !== 'created')<span class="tb-old">{{ $show($old) }}</span>@endif
                      @if ($log->action === 'updated') → @endif
                      @if ($log->action !== 'deleted')<span class="tb-new">{{ $show($new) }}</span>@endif
                    </li>
                  @endforeach
                </ul>
              </td>
            </tr>
          @empty
            <tr><td colspan="6"><x-empty :message="__('No activity found.')" icon="fa-clock-rotate-left" /></td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
  @if ($page > 1 || $hasMore)
    <div class="card-footer d-flex justify-content-between">
      @if ($page > 1)<a class="btn btn-sm btn-outline-secondary mb-0" href="{{ $pageUrl($page - 1) }}">&laquo; {{ __('Newer') }}</a>@else<span></span>@endif
      @if ($hasMore)<a class="btn btn-sm btn-outline-secondary mb-0" href="{{ $pageUrl($page + 1) }}">{{ __('Older') }} &raquo;</a>@endif
    </div>
  @endif
</div>
@endsection
