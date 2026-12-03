@extends('layouts.app')

@section('title', $branch->name)

@push('styles')
<style>
  #staff-table td, #staff-table th, #students-table td, #students-table th { padding: .45rem !important; font-size: .8rem !important; }
</style>
@endpush

@section('body')
<div class="card mb-4">
  <div class="card-body d-flex justify-content-between align-items-start flex-wrap gap-3">
    <div>
      <h5 class="mb-1">{{ $branch->name }} @if ($branch->code)<span class="badge bg-gradient-secondary ms-1">{{ $branch->code }}</span>@endif
        @unless ($branch->is_active)<span class="badge bg-gradient-danger ms-1">{{ __('Inactive') }}</span>@endunless</h5>
      <p class="text-sm mb-1">{{ $branch->displayName() }}</p>
      <p class="text-sm text-secondary mb-0">
        @if ($branch->address)<i class="fa-solid fa-location-dot me-1"></i>{{ collect(explode(chr(10), $branch->address))->map(fn ($l) => trim($l))->filter()->implode(', ') }}@endif
        @if ($branch->phone)<span class="ms-3"><i class="fa-solid fa-phone me-1"></i>{{ $branch->phone }}</span>@endif
      </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <a href="{{ route('branch.performance', ['branch' => $branch->id]) }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-chart-column me-1"></i>{{ __('Performance') }}</a>
      <a href="{{ route('branch.transfer', ['to' => $branch->id]) }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-user-plus me-1"></i>{{ __('Add people from other branches') }}</a>
      <a href="{{ route('branch.edit', $branch) }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit') }}</a>
    </div>
  </div>
</div>

<form method="POST" action="{{ route('branch.transfer.store') }}" data-confirm="{{ __('Move the selected people to the chosen branch?') }}">
  @csrf
  <input type="hidden" name="back" value="branch">
  <input type="hidden" name="from_branch" value="{{ $branch->id }}">

  <div class="row g-4">
    <div class="col-xl-5">
      <div class="card h-100">
        <div class="card-header pb-0"><h6 class="mb-0">{{ __('Staff') }} <span class="text-secondary text-sm">({{ $staff->count() }})</span></h6></div>
        <div class="card-body">
          <table id="staff-table" class="table table-striped align-middle">
            <thead>
              <tr>
                <th class="no-sort"><input type="checkbox" class="form-check-input" data-check-all="staff" aria-label="{{ __('Select all') }}"></th>
                <th>{{ __('Name') }}</th>
                <th>{{ __('Role') }}</th>
                <th>{{ __('Status') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($staff as $u)
                <tr>
                  <td><input type="checkbox" class="form-check-input" name="people[]" value="user:{{ $u->id }}" data-group="staff"></td>
                  <td><a href="{{ route('user.edit', $u) }}" class="text-body">{{ $u->name }}</a><div class="text-xs text-secondary">{{ $u->username }}</div></td>
                  <td>{{ __(ucfirst($u->role)) }}</td>
                  <td>{!! $u->is_active ? '<span class="tb-yes">'.e(__('Active')).'</span>' : '<span class="text-danger">'.e(__('Inactive')).'</span>' !!}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-xl-7">
      <div class="card h-100">
        <div class="card-header pb-0"><h6 class="mb-0">{{ __('Students') }} <span class="text-secondary text-sm">({{ $students->count() }})</span></h6></div>
        <div class="card-body">
          <table id="students-table" class="table table-striped align-middle">
            <thead>
              <tr>
                <th class="no-sort"><input type="checkbox" class="form-check-input" data-check-all="students" aria-label="{{ __('Select all') }}"></th>
                <th>{{ __('Name') }}</th>
                <th>{{ __('School') }}</th>
                <th>{{ __('Level') }}</th>
                <th>{{ __('Status') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($students as $s)
                <tr>
                  <td><input type="checkbox" class="form-check-input" name="people[]" value="student:{{ $s->id }}" data-group="students"></td>
                  <td>{{ $s->displayName() }}</td>
                  <td>{{ $s->school->name ?? '' }}</td>
                  <td>{{ $s->level }}</td>
                  <td data-order="{{ $s->is_active ? 0 : 1 }}">{!! $s->is_active ? '<span class="tb-yes">'.e(__('Active')).'</span>' : '<span class="text-danger">'.e(__('Inactive')).'</span>' !!}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="card mt-4">
    <div class="card-body">
      <h6 class="mb-3">{{ __('Move selected people to another branch') }}</h6>
      @if ($otherBranches->isEmpty())
        <p class="text-sm text-secondary mb-0">{{ __('Add another branch first.') }}</p>
      @else
        <div class="row g-3 align-items-end">
          <div class="col-md-4">
            <label class="form-label" for="to_branch_id">{{ __('Move to') }} *</label>
            <select class="form-select" id="to_branch_id" name="to_branch_id" required>
              @foreach ($otherBranches as $b)
                <option value="{{ $b->id }}">{{ $b->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-5">
            <label class="form-label" for="note">{{ __('Note') }}</label>
            <input type="text" class="form-control" id="note" name="note" placeholder="{{ __('e.g. Family moved house') }}" autocomplete="off">
          </div>
          <div class="col-md-3">
            <button type="submit" class="btn bg-gradient-primary mb-0 w-100"><i class="fa-solid fa-right-left me-1"></i>{{ __('Move') }}</button>
          </div>
        </div>
        <p class="text-xs text-secondary mt-3 mb-0">{{ __('Old bills, salaries and approved leave stay with this branch. A student\'s running 1-to-1 classes and a teacher\'s pending leave move with them.') }}</p>
      @endif
    </div>
  </div>
</form>

@include('layouts.partials.datatables', ['table' => '#staff-table, #students-table', 'options' => ['paging' => false, 'order' => [], 'columnDefs' => [['orderable' => false, 'targets' => 'no-sort']]]])
@push('scripts')
<script>
  document.querySelectorAll('[data-check-all]').forEach(function (box) {
    box.addEventListener('change', function () {
      document.querySelectorAll('input[data-group="' + box.dataset.checkAll + '"]').forEach(function (c) {
        if (c.closest('tr').offsetParent !== null) c.checked = box.checked; // only rows shown by the search
      });
    });
  });
</script>
@endpush
@endsection
