{{--
  Branch picker for forms. Only the superadmin sees it: admins and teachers always save into their own branch.
  Params: $record (model being edited, optional), $class (wrapper CSS class), $hint (text under a saved record's branch),
  $default (branch id chosen at first on a new record, optional).
  A saved record's branch is shown read-only; students and staff move branch through Branches > Transfer.
--}}
@superadmin
  @php $record = $record ?? null; @endphp
  <div class="{{ $class ?? 'col-md-6' }}">
    <label class="form-label tb-required" for="branch_id">{{ __('Branch') }}</label>
    @if ($record && $record->exists)
      <input type="text" class="form-control" value="{{ $record->branch?->name }}" data-summary-name="branch_id" readonly>
      @isset($hint)<div class="tb-help">{{ $hint }}</div>@endisset
    @else
      <select class="form-select form-control" id="branch_id" name="branch_id" required>
        @foreach (\App\Models\Branch::options() as $b)
          <option value="{{ $b->id }}" @selected(old('branch_id', $default ?? \App\Support\BranchContext::selectedId()) == $b->id)>{{ $b->name }}</option>
        @endforeach
      </select>
    @endif
  </div>
@endsuperadmin
