@extends('layouts.app')

@section('title', __('Attendance'))

@section('body')
{{-- Attendance of one 1-to-1 make-up / cover lesson with a note (same as attendance.take for the other lessons). --}}
<x-page-header :title="\App\Support\ClassSessions::title($makeup->oneToOneClass)" :subtitle="__($makeup->makeup_date->format('l')).', '.$makeup->makeup_date->format('d M Y').' · '.$makeup->timeRange().($makeup->teacher ? ' · '.$makeup->teacher->name : '')" />
<form method="POST" action="{{ route('makeup.attend', $makeup->id) }}">
  @csrf
  <input type="hidden" name="back" value="{{ $back }}">
  <div class="card">
    <div class="tb-card-head"><h2 class="tb-card-title">{{ $makeup->isCover() ? __('Cover') : __('Make-up') }}</h2></div>
    <div class="card-body p-0 table-responsive">
      <table class="table align-middle tb-list mb-0 tb-stack-sm">
        <thead><tr><th>{{ __('Student') }}</th><th>{{ __('Status') }}</th><th>{{ __('Note') }}</th><th>{{ __('Last updated') }}</th></tr></thead>
        <tbody>
          <tr>
            <td><span class="tb-att-name">{{ $makeup->student?->name }}</span>@if ($makeup->student?->c_name)<span class="tb-att-sub">{{ $makeup->student->c_name }}</span>@endif</td>
            <td>
              <div class="tb-att-seg" role="group" aria-label="{{ __('Status') }}">
                @foreach (['present' => 'fa-check', 'absent' => 'fa-xmark'] as $st => $icon)
                  <input type="radio" class="btn-check" name="attendance" id="mu-{{ $st }}" value="{{ $st }}" @checked(old('attendance', $makeup->attendance) === $st) required>
                  <label class="btn tb-att-{{ $st }} mb-0" for="mu-{{ $st }}"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i>{{ __(\App\Models\ClassAttendance::STATUSES[$st]) }}</label>
                @endforeach
              </div>
              @error('attendance')<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
            </td>
            <td><input type="text" class="form-control form-control-sm" name="attendance_note" value="{{ old('attendance_note', $makeup->attendance_note) }}" maxlength="150" placeholder="{{ __('optional') }}" aria-label="{{ __('Note') }}"></td>
            <td class="text-xs text-secondary text-nowrap">@if ($makeup->attendance){{ $makeup->updated_at?->format('d M H:i') }}<span class="d-block">{{ $makeup->markedBy?->name }}</span>@else — @endif</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="tb-att-foot">
      <span class="tb-help mb-0"></span>
      <div class="d-flex gap-2">
        <a href="{{ $back }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
        <button type="submit" class="btn btn-primary mb-0">{{ __('Save attendance') }}</button>
      </div>
    </div>
  </div>
</form>
@endsection
