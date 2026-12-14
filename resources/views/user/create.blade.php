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
              @unless (isset($user))
                <div class="form-text">{{ __('Used to log in. Default password is :password.', ['password' => \App\Http\Controllers\UserController::DEFAULT_PASSWORD]) }}</div>
              @endunless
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
            @superadmin
              <div class="col-md-6">
                <label class="form-label" for="role">{{ __('Role') }}</label>
                <select class="form-select" id="role" name="role">
                  <option value="teacher" @selected(old('role', $user->role ?? 'teacher') === 'teacher')>{{ __('Teacher') }}</option>
                  <option value="admin" @selected(old('role', $user->role ?? 'teacher') === 'admin')>{{ __('Admin') }}</option>
                </select>
                <div class="form-text">{{ __('An admin manages one branch.') }}</div>
              </div>
            @endsuperadmin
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

      <div class="card">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-calendar-check"></i>{{ __('Salary & leave') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-12">
              <label class="form-label" for="handling_teacher_id">{{ __('Handling teacher') }}</label>
              <select class="form-select" id="handling_teacher_id" name="handling_teacher_id">
                <option value="">{{ __('None') }}</option>
                @foreach (\App\Models\User::allBranches()->whereIn('role', ['teacher', 'admin'])->where('is_active', 1)->when(isset($user), fn ($q) => $q->whereKeyNot($user->id))->orderBy('name')->get(['id', 'name']) as $h)
                  <option value="{{ $h->id }}" @selected((string) old('handling_teacher_id', $user->handling_teacher_id ?? '') === (string) $h->id)>{{ $h->name }}</option>
                @endforeach
              </select>
              <div class="form-text">{{ __('Earns the handling % of this teacher\'s 1-to-1 commission.') }}</div>
            </div>
            @superadmin
            <div class="col-md-12">
              <label class="form-label" for="basic_salary">{{ __('Basic salary (RM / month)') }}</label>
              <input type="number" step="0.01" min="0" class="form-control" id="basic_salary" name="basic_salary" value="{{ old('basic_salary', $user->basic_salary ?? '') }}">
              <div class="form-text">{{ __('Commission from completed 1-to-1 lessons is added every month. Leave 0 for a teacher paid by commission only.') }}</div>
            </div>
            <div class="col-12">
              <p class="text-sm font-weight-bold mb-1">{{ __('Every month (RM)') }}</p>
              <p class="text-xs text-secondary mb-2">{{ __('Filled into a new payslip when you press "Fill basic salary & 1-to-1 commission" on Add Salary. Leave empty if not used.') }}</p>
              <div class="row g-2">
                @foreach ([
                  'allowances' => __('Allowance'), 'income_tax' => __('Income tax (PCB)'),
                  'epf' => __('EPF (employee)'), 'employer_epf' => __('EPF (employer)'),
                  'socso' => __('SOCSO (employee)'), 'employer_socso' => __('SOCSO (employer)'),
                  'eis' => __('EIS (employee)'), 'employer_eis' => __('EIS (employer)'),
                ] as $field => $label)
                  <div class="col-6">
                    <label class="form-label text-xs mb-1" for="{{ $field }}">{{ $label }}</label>
                    <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $user->{$field} ?? '') }}">
                  </div>
                @endforeach
              </div>
            </div>
            @endsuperadmin
            <div class="col-md-6">
              <label class="form-label" for="join_date">{{ __('Join date') }}</label>
              <input type="date" class="form-control" id="join_date" name="join_date" value="{{ old('join_date', isset($user) ? $user->join_date?->toDateString() : '') }}">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="probation_months">{{ __('Probation (months)') }}</label>
              <input type="number" min="0" max="24" class="form-control" id="probation_months" name="probation_months" value="{{ old('probation_months', $user->probation_months ?? '') }}">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="no_of_annual_leave">{{ __('Annual leave (days / year)') }}</label>
              <input type="number" min="0" class="form-control" id="no_of_annual_leave" name="no_of_annual_leave" value="{{ old('no_of_annual_leave', $user->no_of_annual_leave ?? '') }}">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="no_of_sick_leave">{{ __('Sick leave (days / year)') }}</label>
              <input type="number" min="0" class="form-control" id="no_of_sick_leave" name="no_of_sick_leave" value="{{ old('no_of_sick_leave', $user->no_of_sick_leave ?? '') }}">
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
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Staff summary') }}</h2></div>
        <div class="card-body">
          <div class="text-center mb-3">
            <span class="tb-user-icon tb-user-icon-lg" aria-hidden="true"><i class="fa-regular fa-user"></i></span>
            <div class="tb-cell-title mt-2">{{ isset($user) ? $user->name : __('New teacher') }}</div>
            @isset($user)<div class="tb-cell-sub">{{ $user->username }} · {{ __(ucfirst($user->role ?? 'teacher')) }}@if ($user->branch) · {{ $user->branch->name }}@endif</div>@endisset
          </div>
          @isset($user)
            <div class="tb-summary text-sm">
              <div class="d-flex justify-content-between"><span>{{ __('Status') }}</span><x-status :value="$user->is_active ? 'active' : 'inactive'" :label="$user->is_active ? __('Active') : __('Inactive')" /></div>
              @if (method_exists($user, 'leaveBalance'))
                <div class="d-flex justify-content-between"><span>{{ __('Annual leave') }}</span><strong>{{ $user->leaveBalance('annual') }} / {{ $user->leaveEntitlement('annual') }}</strong></div>
                <div class="d-flex justify-content-between"><span>{{ __('Sick leave') }}</span><strong>{{ $user->leaveBalance('sick') }} / {{ (int) $user->no_of_sick_leave }}</strong></div>
              @endif
            </div>
          @endisset
          <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
            <a href="{{ route('user.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
            <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>
@endsection
