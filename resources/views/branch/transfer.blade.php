@extends('layouts.app')

@section('title', __('Transfer between branches'))

@section('body')
<x-page-header :subtitle="__('Move students or teachers to another branch.')" :title="__('Transfer between branches')" />
<div class="row g-4">
  <div class="col-xl-6">
    <div class="card">
      <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Move students or teachers to another branch') }}</h6></div>
      <div class="card-body">
        <form method="POST" action="{{ route('branch.transfer.store') }}">
          @csrf
          <div class="row g-3">
            <div class="col-md-12">
              <label class="form-label tb-required" for="people">{{ __('Who') }}</label>
              <select class="form-select tb-select2" id="people" name="people[]" multiple required data-placeholder="{{ __('Type a name...') }}">
                @foreach ($branches as $b)
                  @if ($students->has($b->id))
                    <optgroup label="{{ __('Students') }} · {{ $b->name }}">
                      @foreach ($students[$b->id] as $s)
                        <option value="student:{{ $s->id }}" @selected(in_array('student:'.$s->id, old('people', [])))>{{ $s->displayName() }}{{ $s->is_active ? '' : ' ('.__('Inactive').')' }} — {{ $b->name }}</option>
                      @endforeach
                    </optgroup>
                  @endif
                  @if ($staff->has($b->id))
                    <optgroup label="{{ __('Teachers') }} · {{ $b->name }}">
                      @foreach ($staff[$b->id] as $u)
                        <option value="user:{{ $u->id }}" @selected(in_array('user:'.$u->id, old('people', [])))>{{ $u->name }} — {{ $b->name }}</option>
                      @endforeach
                    </optgroup>
                  @endif
                @endforeach
              </select>
              <div class="form-text">{{ __('You can pick many people at once.') }}</div>
            </div>
            <div class="col-md-6">
              <label class="form-label tb-required" for="to_branch_id">{{ __('Move to') }}</label>
              <select class="form-select" id="to_branch_id" name="to_branch_id" required>
                <option value="">{{ __('-- Select Branch --') }}</option>
                @foreach ($activeBranches as $b)
                  <option value="{{ $b->id }}" @selected(old('to_branch_id', $toId) == $b->id)>{{ $b->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="note">{{ __('Note') }}</label>
              <input type="text" class="form-control" id="note" name="note" value="{{ old('note') }}" placeholder="{{ __('e.g. Family moved house') }}" autocomplete="off">
            </div>
            @include('branch._unpaid_bills')
          </div>
          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn bg-gradient-primary mb-0"><i class="fa-solid fa-right-left me-1"></i>{{ __('Move') }}</button>
            <a href="{{ route('branch.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-xl-6">
    <div class="card">
      <div class="card-body text-sm">
        <h6 class="tb-card-title mb-2">{{ __('What moves?') }}</h6>
        <ul class="mb-0 ps-3">
          <li>{{ __('Student: the student, their running 1-to-1 classes and their pickups (choose a new driver). A month is billed by one branch only.') }}</li>
          <li>{{ __('Secondary class: a group stays in its branch, so the student is moved by hand.') }}</li>
          <li>{{ __('Teacher or admin: the person and their pending leave. They now see only the new branch.') }}</li>
          <li>{{ __('Old bills, receipts, salaries and approved leave stay with the old branch, so old reports do not change.') }}</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<x-filter-row table="#transfer-table" />
<div class="card mt-4">
  <div class="card-header pb-0"><h6 class="tb-card-title">{{ __('Transfer history') }}</h6></div>
  <div class="card-body">
    <table id="transfer-table" class="table table-striped align-middle">
      <thead>
        <tr>
          <th>{{ __('Date') }}</th>
          <th>{{ __('Who') }}</th>
          <th>{{ __('From') }}</th>
          <th>{{ __('To') }}</th>
          <th>{{ __('Note') }}</th>
          <th>{{ __('By') }}</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($history as $t)
          @php $p = $t->transferable; @endphp
          <tr>
            <td data-order="{{ $t->created_at->timestamp }}">{{ $t->created_at->format('d M Y H:i') }}</td>
            <td>
              @if ($p instanceof \App\Models\Student) {{ $p->displayName() }} <span class="text-xs text-secondary">· {{ __('Student') }}</span>
              @elseif ($p) {{ $p->name }} <span class="text-xs text-secondary">· {{ __(ucfirst($p->role)) }}</span>
              @else <span class="text-secondary">{{ __('(deleted)') }}</span>
              @endif
            </td>
            <td>{{ $t->fromBranch?->name ?? '—' }}</td>
            <td>{{ $t->toBranch?->name }}</td>
            <td>{{ $t->note }}</td>
            <td>{{ $t->transferredBy?->name }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
@include('layouts.partials.datatables', ['table' => '#transfer-table', 'options' => ['order' => [[0, 'desc']]]])
@push('scripts')
<script>
  if (window.jQuery && jQuery.fn.select2) { jQuery('.tb-select2').select2({ width: '100%', placeholder: jQuery('#people').data('placeholder') }); }
</script>
@endpush
@endsection
