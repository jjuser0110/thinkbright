@extends('layouts.app')

@section('title', $branch->name)

@section('body')
<x-page-header :title="$branch->name" :subtitle="$branch->displayName()">
  <a href="{{ route('branch.performance', ['branch' => $branch->id]) }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-chart-column me-1"></i>{{ __('Performance') }}</a>
  <a href="{{ route('branch.transfer', ['to' => $branch->id]) }}" class="btn btn-sm btn-outline-primary mb-0"><i class="fa-solid fa-user-plus me-1"></i>{{ __('Add people from other branches') }}</a>
  <a href="{{ route('branch.edit', $branch) }}" class="btn btn-sm bg-gradient-primary mb-0"><i class="fas fa-pencil-alt me-1"></i>{{ __('Edit') }}</a>
</x-page-header>
<div class="card mb-4">
  <div class="card-body py-3 d-flex flex-wrap align-items-center gap-3 text-sm">
    @if ($branch->code)<span class="tb-status tb-status-neutral">{{ $branch->code }}</span>@endif
    <x-status :value="$branch->is_active ? 'active' : 'inactive'" :label="$branch->is_active ? __('Active') : __('Inactive')" />
    @if ($branch->address)<span class="text-secondary"><i class="fa-solid fa-location-dot me-1"></i>{{ collect(explode(chr(10), $branch->address))->map(fn ($l) => trim($l))->filter()->implode(', ') }}</span>@endif
    @if ($branch->phone)<span class="text-secondary"><i class="fa-solid fa-phone me-1"></i>{{ $branch->phone }}</span>@endif
    @if ($admins->isNotEmpty())<span class="text-secondary"><i class="fa-solid fa-user-shield me-1"></i>{{ __('Admins') }}: @foreach ($admins as $a)<a href="{{ route('admin_account.edit', $a->id) }}">{{ $a->name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</span>@endif
  </div>
</div>

<form method="POST" action="{{ route('branch.transfer.store') }}" data-confirm="{{ __('Move the selected people to the chosen branch?') }}">
  @csrf
  <input type="hidden" name="back" value="branch">
  <input type="hidden" name="from_branch" value="{{ $branch->id }}">

  <div class="row g-4">
    <div class="col-xl-5">
      <div class="card h-100">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Teachers') }} <span class="text-secondary text-sm">({{ $staff->count() }})</span></h2></div>
        <div class="card-body">
          <table id="staff-table" class="table table-striped align-middle tb-list mb-0">
            <thead>
              <tr>
                <th class="no-sort" style="width:2.5rem"><input type="checkbox" class="form-check-input" data-check-all="staff" aria-label="{{ __('Select all') }}"></th>
                <th>{{ __('Name') }}</th>
                <th>{{ __('Status') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($staff as $u)
                <tr>
                  <td><input type="checkbox" class="form-check-input" name="people[]" value="user:{{ $u->id }}" data-group="staff"></td>
                  <td data-order="{{ $u->name }}"><a href="{{ route('user.edit', $u) }}" class="tb-cell-title d-inline text-body">{{ $u->name }}</a><div class="text-xs text-secondary">{{ $u->username }}</div></td>
                  <td><x-status :value="$u->is_active ? 'active' : 'inactive'" :label="$u->is_active ? __('Active') : __('Inactive')" /></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-xl-7">
      <div class="card h-100">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Students') }} <span class="text-secondary text-sm">({{ $students->count() }})</span></h2></div>
        <div class="card-body">
          <table id="students-table" class="table table-striped align-middle tb-list mb-0">
            <thead>
              <tr>
                <th class="no-sort" style="width:2.5rem"><input type="checkbox" class="form-check-input" data-check-all="students" aria-label="{{ __('Select all') }}"></th>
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
                  <td data-order="{{ $s->name }}"><a href="{{ route('student.show', $s) }}" class="tb-cell-title d-inline text-body">{{ $s->displayName() }}</a></td>
                  <td>{{ $s->school->name ?? '' }}</td>
                  <td>{{ $s->levelName() }}</td>
                  <td data-order="{{ $s->is_active ? 0 : 1 }}"><x-status :value="$s->is_active ? 'active' : 'inactive'" :label="$s->is_active ? __('Active') : __('Inactive')" /></td>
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
      <h6 class="tb-card-title mb-3">{{ __('Move selected people to another branch') }}</h6>
      @if ($otherBranches->isEmpty())
        <p class="text-sm text-secondary mb-0">{{ __('Add another branch first.') }}</p>
      @else
        <div class="row g-3 align-items-end">
          <div class="col-md-4">
            <label class="form-label tb-required" for="to_branch_id">{{ __('Move to') }}</label>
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
          @include('branch._unpaid_bills', ['class' => 'col-md-9'])
          <div class="col-md-3">
            <button type="submit" class="btn bg-gradient-primary mb-0 w-100"><i class="fa-solid fa-right-left me-1"></i>{{ __('Move') }}</button>
          </div>
        </div>
        <p class="text-xs text-secondary mt-3 mb-0">{{ __('Old bills, salaries and approved leave stay with this branch. A student\'s running 1-to-1 classes and pickups, and a teacher\'s pending leave move with them.') }}</p>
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
