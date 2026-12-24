{{-- Transfer forms: who bills a moved student's unpaid bills of this month and later. Params: $class (wrapper CSS class). --}}
<div class="{{ $class ?? 'col-md-12' }}">
  <label class="form-label" for="unpaid_bills">{{ __('Student\'s unpaid bills (this month and later)') }}</label>
  <select class="form-select" id="unpaid_bills" name="unpaid_bills">
    <option value="keep" @selected(old('unpaid_bills', 'keep') === 'keep')>{{ __('Stay with the old branch') }}</option>
    <option value="move" @selected(old('unpaid_bills') === 'move')>{{ __('Move to the new branch') }}</option>
  </select>
</div>
