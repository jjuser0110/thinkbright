@extends('layouts.app')

@section('title', isset($user) ? __('Edit Teacher') : __('Add Teacher'))

@section('body')
<x-page-header :title="isset($user) ? __('Edit Teacher') : __('Add Teacher')" :subtitle="isset($user) ? $user->name : null" />
<form method="POST" action="{{ isset($user) ? route('user.update', $user) : route('user.store') }}">
  @csrf
  <div class="row g-4 tb-form-layout">
    <div class="col-lg-8">
      <div class="card mb-4">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-regular fa-id-card"></i>{{ __('Personal details') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            @include('branch._field', ['record' => $user ?? null, 'hint' => __('To move this person to another branch, use Branches > Transfer.')])
            <div class="col-md-6">
              <label class="form-label tb-required" for="name">{{ __('Name') }}</label>
              <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $user->name ?? '') }}" required autocomplete="off">
            </div>
            <div class="col-md-6">
              <label class="form-label tb-required" for="username">{{ __('Username') }}</label>
              <input type="text" class="form-control" id="username" name="username" value="{{ old('username', $user->username ?? '') }}" {{ isset($user) ? 'readonly' : 'required' }} autocomplete="off">
            </div>
            <div class="col-md-6">
              <x-password-set :editing="isset($user)" />
            </div>
            <div class="col-md-6">
              <label class="form-label" for="shortname">{{ __('Shortname') }}</label>
              <input type="text" class="form-control" id="shortname" name="shortname" value="{{ old('shortname', $user->shortname ?? '') }}" autocomplete="off">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="ic">{{ __('IC') }}</label>
              <input type="text" class="form-control" id="ic" name="ic" value="{{ old('ic', $user->ic ?? '') }}" autocomplete="off">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="contact">{{ __('Contact') }}</label>
              <input type="text" class="form-control" id="contact" name="contact" value="{{ old('contact', $user->contact ?? '') }}" autocomplete="off">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="is_active">{{ __('Status') }}</label>
              <select class="form-select" id="is_active" name="is_active">
                <option value="1" @selected(old('is_active', $user->is_active ?? 1) == 1)>{{ __('Active') }}</option>
                <option value="0" @selected(old('is_active', $user->is_active ?? 1) == 0)>{{ __('Inactive') }}</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-money-bill-wave"></i>{{ __('Salary') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            @if (\App\Support\Statutory::canSet(auth()->user(), $user ?? null))
              @foreach (['basic_salary' => __('Basic salary (RM / month)'), 'allowances' => __('Allowance (RM / month)'), 'income_tax' => __('Income tax (PCB) (RM / month)')] as $field => $label)
                <div class="col-md-4 d-flex flex-column justify-content-end">
                  <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                  <input type="text" inputmode="decimal" pattern="[0-9]*\.?[0-9]*" class="form-control tb-num" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $user->{$field} ?? '') }}">
                </div>
              @endforeach
            @endif
            <div class="col-md-6">
              <label class="form-label" for="handling_teacher_id">{{ __('Handling teacher') }}</label>
              {{-- Type to search; only teachers of this branch (a current one from another branch stays, marked). --}}
              <select class="form-select tb-select2 @error('handling_teacher_id') is-invalid @enderror" id="handling_teacher_id" name="handling_teacher_id" data-placeholder="{{ __('None') }}">
                <option value="">{{ __('None') }}</option>
                @foreach (\App\Http\Controllers\UserController::handlerOptions($user ?? null) as $h)
                  <option value="{{ $h->id }}" @selected((string) old('handling_teacher_id', $user->handling_teacher_id ?? '') === (string) $h->id)>{{ $h->name }}@if ($h->other_branch ?? false) ({{ __('other branch: :name', ['name' => $h->branch?->name ?? '?']) }})@endif</option>
                @endforeach
              </select>
              @error('handling_teacher_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6" id="handling-percent" @unless (old('handling_teacher_id', $user->handling_teacher_id ?? '')) hidden @endunless>
              <label class="form-label" for="handling_commission_percent">{{ __('Handling commission (%)') }}</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="handling_commission_percent" name="handling_commission_percent" value="{{ old('handling_commission_percent', $user->handling_commission_percent ?? '') }}" placeholder="{{ __('Default :pct%', ['pct' => rtrim(rtrim(number_format(\App\Support\Commission::handlingPercent(), 2), '0'), '.')]) }}">
            </div>
          </div>
        </div>
      </div>

      @if (\App\Support\Statutory::canSet(auth()->user(), $user ?? null))
      @php
        $common = \App\Support\Statutory::config();
        $own = \App\Support\Statutory::own($user->id ?? null);
        $posted = old('contributions');
      @endphp
      <div class="card mb-4">
        <div class="tb-card-head">
          <div>
            <h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-building-columns"></i>{{ __('Contributions') }}</h2>
            <p class="tb-help mb-0">{{ __('Switch on what this teacher has. Leave the % empty to use the default.') }}</p>
          </div>
        </div>
        <div class="card-body">
          {{-- Same boxes as Daycare services on the student form. --}}
          <input type="hidden" name="contributions[form]" value="1">
          <div class="row g-3">
            @foreach (['epf' => 'EPF', 'socso' => 'SOCSO', 'sip' => 'EIS'] as $g => $label)
              <div class="col-md-6">
                <div class="border rounded-3 p-3 h-100">
                  <div class="form-check form-switch ps-0 d-flex align-items-center">
                    <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="on_{{ $g }}" name="contributions[{{ $g }}]" value="1" @checked($posted ? ! empty($posted[$g]) : $own[$g])>
                    <label class="form-check-label mb-0 font-weight-bold d-flex align-items-center" for="on_{{ $g }}">{{ __($label) }}</label>
                  </div>
                  <div class="row g-2 mt-0" id="own_{{ $g }}">
                    @foreach (['employee' => __('Employee custom %'), 'employer' => __('Employer custom %')] as $side => $name)
                      @php $k = $g.'_'.$side; @endphp
                      <div class="col-6">
                        <label class="form-label text-xs mb-1" for="own_{{ $k }}">{{ $name }}</label>
                        <input type="text" inputmode="decimal" pattern="[0-9]*\.?[0-9]*" class="form-control form-control-sm tb-num @error("contributions.$k") is-invalid @enderror" id="own_{{ $k }}" name="contributions[{{ $k }}]" value="{{ $posted ? ($posted[$k] ?? '') : $own[$k] }}" placeholder="{{ __('Default :pct%', ['pct' => $common[$k]]) }}" data-default="{{ $common[$k] }}" @if ($k === 'epf_employer' && $common['epf_employer_high'] != $common[$k]) title="{{ __('Above RM5,000') }}: {{ $common['epf_employer_high'] }}%" @endif>
                        @error("contributions.$k")<div class="invalid-feedback">{{ $message }}</div>@enderror
                      </div>
                    @endforeach
                  </div>
                </div>
              </div>
            @endforeach
          </div>
        </div>
      </div>
      @endif

      <div class="card">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-calendar-check"></i>{{ __('Leave & bank') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            <div class="{{ $col = \App\Models\User::hasLastDay() ? 'col-md-4' : 'col-md-6' }}">
              <label class="form-label" for="join_date">{{ __('Join date') }}</label>
              <input type="date" class="form-control" id="join_date" name="join_date" value="{{ old('join_date', isset($user) ? $user->join_date?->toDateString() : '') }}">
            </div>
            @if (\App\Models\User::hasLastDay())
            <div class="{{ $col }}">
              <label class="form-label" for="last_day">{{ __('Last day of work') }}</label>
              <input type="date" class="form-control @error('last_day') is-invalid @enderror" id="last_day" name="last_day" value="{{ old('last_day', isset($user) ? $user->last_day?->toDateString() : '') }}">
              @error('last_day')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @endif
            <div class="{{ $col }}">
              <label class="form-label" for="probation_months">{{ __('Probation (months)') }}</label>
              <input type="number" min="0" max="24" class="form-control" id="probation_months" name="probation_months" value="{{ old('probation_months', $user->probation_months ?? '') }}">
            </div>
            @if (\App\Models\User::hasLastDay())<div class="col-12"><div class="form-text mt-0">{{ __('Joined or left during a month: the basic salary of that month is paid by days.') }}</div></div>@endif
            <div class="col-md-6">
              <label class="form-label" for="no_of_annual_leave">{{ __('Annual leave (days / year)') }}</label>
              <input type="number" step="{{ \App\Models\User::halfLeaveDays() ? '0.5' : '1' }}" min="0" class="form-control" id="no_of_annual_leave" name="no_of_annual_leave" value="{{ old('no_of_annual_leave', $user->no_of_annual_leave ?? '') }}">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="no_of_sick_leave">{{ __('Sick leave (days / year)') }}</label>
              <input type="number" step="{{ \App\Models\User::halfLeaveDays() ? '0.5' : '1' }}" min="0" class="form-control" id="no_of_sick_leave" name="no_of_sick_leave" value="{{ old('no_of_sick_leave', $user->no_of_sick_leave ?? '') }}">
            </div>
            <div class="col-12"><div class="form-text mt-0">{{ __('Annual leave above = statutory days, always given (also during probation). Company AL below is extra, earned each month after probation.') }}</div></div>
            <div class="col-md-4">
              <label class="form-label" for="company_al_per_month">{{ __('Company AL / month after probation') }}</label>
              <input type="number" step="0.5" min="0" max="5" class="form-control" id="company_al_per_month" name="company_al_per_month" value="{{ old('company_al_per_month', $user->company_al_per_month ?? '') }}">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="al_carry_forward_limit">{{ __('AL carry forward (max days)') }}</label>
              <input type="number" step="0.5" min="0" max="60" class="form-control" id="al_carry_forward_limit" name="al_carry_forward_limit" value="{{ old('al_carry_forward_limit', $user->al_carry_forward_limit ?? '') }}">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="al_carry_forward_expiry_month">{{ __('Carried AL expires end of') }}</label>
              <select class="form-select" id="al_carry_forward_expiry_month" name="al_carry_forward_expiry_month">
                <option value="">{{ __('Year end') }}</option>
                @foreach (range(1, 12) as $m)
                  <option value="{{ $m }}" @selected((string) old('al_carry_forward_expiry_month', $user->al_carry_forward_expiry_month ?? '') === (string) $m)>{{ __(\Carbon\Carbon::create(2000, $m, 1)->format('F')) }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="bank_id">{{ __('Bank') }}</label>
              <select class="form-select" id="bank_id" name="bank_id">
                <option value="">{{ __('-- Select Bank --') }}</option>
                @foreach ($banks as $bank)
                  <option value="{{ $bank->id }}" @selected(old('bank_id', $user->bank_id ?? null) == $bank->id)>{{ $bank->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="bank_account">{{ __('Bank account no.') }}</label>
              <input type="text" class="form-control" id="bank_account" name="bank_account" value="{{ old('bank_account', $user->bank_account ?? '') }}" autocomplete="off">
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- Summary with the Save button: stays in view while scrolling on desktop, at the bottom on phones. --}}
    <div class="col-lg-4">
      <div class="card tb-summary-card">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Teacher summary') }}</h2></div>
        <div class="card-body">
          <div class="text-center mb-3">
            <span class="tb-user-icon tb-user-icon-lg" aria-hidden="true"><i class="fa-regular fa-user"></i></span>
            <div class="tb-cell-title mt-2">{{ isset($user) ? $user->name : __('New teacher') }}</div>
            @isset($user)<div class="tb-cell-sub">{{ $user->username }}@if ($user->branch) · {{ $user->branch->name }}@endif</div>@endisset
          </div>
          <div class="tb-summary text-sm" id="staff-summary">
            @isset($user)
              <div class="d-flex justify-content-between"><span>{{ __('Status') }}</span><x-status :value="$user->is_active ? 'active' : 'inactive'" :label="$user->is_active ? __('Active') : __('Inactive')" /></div>
            @endisset
            <div class="d-flex justify-content-between gap-3"><span>{{ __('Join date') }}</span><strong data-of="join_date">—</strong></div>
            <div class="d-flex justify-content-between gap-3"><span>{{ __('Bank') }}</span><strong class="text-end"><span data-of="bank_id">—</span> <span data-of="bank_account"></span></strong></div>
            @isset($user)
              <div class="d-flex justify-content-between"><span>{{ __('Annual leave') }}</span><strong>{{ $user->leaveBalance('annual') }} / {{ $user->leaveEntitlement('annual') }}</strong></div>
              <div class="d-flex justify-content-between"><span>{{ __('Sick leave') }}</span><strong>{{ $user->leaveBalance('sick') }} / {{ (float) $user->no_of_sick_leave }}</strong></div>
            @endisset
          </div>
          @if (\App\Support\Statutory::canSet(auth()->user(), $user ?? null))
            <p class="tb-overline mt-3 mb-1">{{ __('Pay settings') }}</p>
            <div class="tb-summary text-sm" id="pay-summary">
              @foreach (['basic_salary' => __('Basic salary'), 'allowances' => __('Allowance'), 'income_tax' => __('Income tax (PCB)')] as $k => $label)
                <div class="d-flex justify-content-between gap-3"><span>{{ $label }} (RM)</span><strong data-pay="{{ $k }}">—</strong></div>
              @endforeach
              @foreach (['epf' => 'EPF', 'socso' => 'SOCSO', 'sip' => 'EIS'] as $g => $label)
                <div class="d-flex justify-content-between gap-3"><span title="{{ __('employee / employer') }}">{{ __($label) }}</span><strong class="text-nowrap" data-group="{{ $g }}"></strong></div>
              @endforeach
            </div>
            <p class="tb-help text-warning mb-0 d-none" id="typed-note">{{ __('60 or older: the rates are different, please type them yourself.') }}</p>
          @endif
          <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
            <a href="{{ route('user.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
            <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>
@push('scripts')
<script>
// The % belongs to the handling teacher picked beside it: no teacher, no %.
document.getElementById('handling_teacher_id').addEventListener('change', function () {
  document.getElementById('handling-percent').hidden = ! this.value;
});
// Searchable list (select2 sends its own events, so tell the page when the choice changes).
if (window.jQuery && jQuery.fn.select2) {
  jQuery('#handling_teacher_id').select2({ width: '100%', allowClear: true, placeholder: @json(__('None')) })
    .on('select2:select select2:clear', function () { this.dispatchEvent(new Event('change')); });
}
  (function () {
    var el = function (k) { return document.getElementById(k); }, pay = el('pay-summary');
    var SIXTY = @json(isset($user) && \App\Support\Statutory::isSixty($user, now()));
    function show(e) {
      // Amounts and % are plain text boxes: only digits and a dot can be typed.
      if (e && e.target.matches('.tb-num') && /[^0-9.]/.test(e.target.value)) e.target.value = e.target.value.replace(/[^0-9.]/g, '');
      document.querySelectorAll('#staff-summary [data-of]').forEach(function (c) {
        var i = el(c.dataset.of), v = i.value;
        if (v && i.tagName === 'SELECT') v = i.options[i.selectedIndex].text.trim();
        if (v && i.type === 'date') v = v.split('-').reverse().join('/');
        c.textContent = v || (c.dataset.of === 'bank_account' ? '' : '—');
      });
      if (!pay) return;
      pay.querySelectorAll('[data-pay]').forEach(function (c) {
        var v = el(c.dataset.pay).value;
        c.textContent = v === '' ? '—' : (+v || 0).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      });
      var typed = false;
      pay.querySelectorAll('[data-group]').forEach(function (c) {
        var g = c.dataset.group, on = el('on_' + g).checked;
        var boxes = ['employee', 'employer'].map(function (side) { return el('own_' + g + '_' + side); });
        el('own_' + g).hidden = !on;   // off: hidden, but the % is kept for when it is switched on again
        // Empty = the default rate (Statutory::DEFAULTS), data-default.
        c.textContent = !on ? @json(__('Off')) : boxes.map(function (box) { return (box.value || box.dataset.default) + '%'; }).join(' | ');
        typed = typed || (SIXTY && on && (boxes[0].value === '' || boxes[1].value === ''));
      });
      el('typed-note').classList.toggle('d-none', !typed);
    }
    el('staff-summary').closest('form').addEventListener('input', show);
    show();
  })();
</script>
@endpush
@endsection
