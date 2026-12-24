@extends('layouts.app')

@section('title', isset($student) ? __('Edit Student') : __('Add Student'))

@section('body')
@php $s = $student ?? null; @endphp
<x-page-header :title="$s ? __('Edit Student') : __('Add Student')" :subtitle="$s ? $s->name.' · '.__('Update student details, parent contacts and the services they use.') : __('Student details, parent contacts and the services they use.')" />
<form method="POST" action="{{ $s ? route('student.update', $s) : route('student.store') }}" id="student-form">
  @csrf
  <div class="row g-4 tb-form-layout">
    <div class="col-xl-8">
      <div class="card" id="details">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-regular fa-id-card"></i>{{ __('Student details') }}</h2></div>
        <div class="card-body">
          <div class="row g-3">
            @include('branch._field', ['record' => $s, 'class' => 'col-md-12', 'hint' => __('To move this student to another branch, use Branches > Transfer.')])
            <div class="col-md-6">
              <label class="form-label tb-required" for="name">{{ __('Student Name') }}</label>
              <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $s->name ?? '') }}" required autocomplete="off">
              @error('name')<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
              <label class="form-label" for="c_name">{{ __('Chinese Name') }}</label>
              <input type="text" class="form-control" id="c_name" name="c_name" value="{{ old('c_name', $s->c_name ?? '') }}" autocomplete="off">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="dob">{{ __('Date of birth') }}</label>
              <input type="date" class="form-control" id="dob" name="dob" value="{{ old('dob', $s->dob ?? '') }}">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="ic">{{ __('IC') }}</label>
              <input type="text" class="form-control" id="ic" name="ic" value="{{ old('ic', $s->ic ?? '') }}" autocomplete="off">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="deposit">{{ __('Deposit (RM)') }}</label>
              <input type="number" step="0.01" min="0" class="form-control" id="deposit" name="deposit" value="{{ old('deposit', $s->deposit ?? '') }}">
            </div>
            <div class="col-md-6">
              @php $typing = (string) old('new_school') !== ''; @endphp
              <button type="button" class="btn btn-link btn-sm p-0 mb-0 float-end" id="new-school-toggle" data-new="+ {{ __('New school') }}" data-cancel="{{ __('Cancel') }}">{{ $typing ? __('Cancel') : '+ '.__('New school') }}</button>
              <label class="form-label" for="school_id">{{ __('School') }}</label>
              <input type="text" class="form-control" id="new_school" name="new_school" value="{{ old('new_school') }}" maxlength="255" required autocomplete="off" aria-label="{{ __('New school') }}" @unless ($typing) hidden disabled @endunless>
              <select id="school_id" name="school_id" class="form-select tb-select2" data-placeholder="{{ __('-- Select School --') }}" @if ($typing) hidden @endif>
                <option value="">{{ __('-- Select School --') }}</option>
                @foreach ($school as $sc)
                  <option value="{{ $sc->id }}" @selected(old('school_id', $s->school_id ?? null) == $sc->id)>{{ $sc->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="level">{{ __('Level') }}</label>
              @php $lv = (string) old('level', $s->level ?? ''); @endphp
              <select class="form-select @error('level') is-invalid @enderror" id="level" name="level">
                <option value="">—</option>
                <optgroup label="{{ __('Primary') }}">@foreach (array_slice(\App\Models\Student::LEVELS, 0, 6, true) as $n => $name)<option value="{{ $n }}" @selected($lv === (string) $n)>{{ __($name) }}</option>@endforeach</optgroup>
                <optgroup label="{{ __('Secondary') }}">@foreach (array_slice(\App\Models\Student::LEVELS, 6, 6, true) as $n => $name)<option value="{{ $n }}" @selected($lv === (string) $n)>{{ __($name) }}</option>@endforeach</optgroup>
              </select>
              @error('level')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
              <label class="form-label" for="class">{{ __('Class') }}</label>
              <input type="text" class="form-control" id="class" name="class" value="{{ old('class', $s->class ?? '') }}" autocomplete="off">
            </div>
            <div class="col-md-4">
              <label class="form-label" for="is_active">{{ __('Status') }}</label>
              <select class="form-select" id="is_active" name="is_active">
                <option value="1" @selected(old('is_active', $s->is_active ?? 1) == 1)>{{ __('Active') }}</option>
                <option value="0" @selected(old('is_active', $s->is_active ?? 1) == 0)>{{ __('Inactive') }}</option>
              </select>
            </div>
            {{-- Leaving with bills already made for later months: cancel them or keep them (shown when Inactive is chosen). --}}
            @if ($s && $s->is_active && $laterBills->isNotEmpty())
              <div class="col-md-8" id="later-bills" hidden>
                <label class="form-label" for="later_bills">{{ __('Unpaid bills after this month') }}</label>
                <select class="form-select" id="later_bills" name="later_bills" disabled>
                  <option value="cancel" @selected(old('later_bills') !== 'keep')>{{ __('Cancel them') }}</option>
                  <option value="keep" @selected(old('later_bills') === 'keep')>{{ __('Keep them') }}</option>
                </select>
                <div class="tb-help">{{ implode(', ', \App\Support\StudentStatus::billNames($laterBills)) }}</div>
              </div>
            @endif
          </div>
        </div>
      </div>

      <div class="card" id="parents">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-user-group"></i>{{ __('Parents') }}</h2></div>
        <div class="card-body">
          @foreach (['' => __('Parent 1'), '_2' => __('Parent 2')] as $sfx => $title)
            <p class="tb-overline mb-2 {{ $sfx ? 'mt-3' : '' }}">{{ $title }}</p>
            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label" for="parent_name{{ $sfx }}">{{ __('Name') }}</label>
                <input type="text" class="form-control" id="parent_name{{ $sfx }}" name="parent_name{{ $sfx }}" value="{{ old('parent_name'.$sfx, $s?->{'parent_name'.$sfx}) }}" autocomplete="off">
              </div>
              <div class="col-md-4">
                <label class="form-label" for="parent_relation{{ $sfx }}">{{ __('Relationship') }}</label>
                <input type="text" class="form-control" id="parent_relation{{ $sfx }}" name="parent_relation{{ $sfx }}" value="{{ old('parent_relation'.$sfx, $s?->{'parent_relation'.$sfx}) }}" autocomplete="off">
              </div>
              <div class="col-md-4">
                <label class="form-label" for="parent_contact{{ $sfx }}">{{ __('Contact No') }}</label>
                <input type="text" class="form-control" id="parent_contact{{ $sfx }}" name="parent_contact{{ $sfx }}" value="{{ old('parent_contact'.$sfx, $s?->{'parent_contact'.$sfx}) }}" autocomplete="off">
              </div>
              {{-- Login: follows the phone number until something else is typed. A login that exists keeps its password unless "Change Password" is pressed. --}}
              @php
                $login = $s?->parents->first(fn ($p) => $p->parentPhone() === \App\Models\User::phoneUsername($s->{'parent_contact'.$sfx}));
              @endphp
              <div class="col-md-6">
                <label class="form-label" for="parent_username{{ $sfx }}">{{ __('Username') }}</label>
                <input type="text" class="form-control @error('parent_username'.$sfx) is-invalid @enderror" id="parent_username{{ $sfx }}" name="parent_username{{ $sfx }}" value="{{ old('parent_username'.$sfx, $login?->username) }}" maxlength="50" placeholder="{{ __('Phone number') }}" autocomplete="off" data-parent-login="{{ $sfx }}" data-phone="{{ $login?->parentPhone() }}" data-saved="{{ $login?->username }}">
                @error('parent_username'.$sfx)<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
              <div class="col-md-6">
                <button type="button" class="btn btn-link btn-sm p-0 mb-0 float-end" id="parent_password_cancel{{ $sfx }}" hidden>{{ __('Cancel') }}</button>
                <label class="form-label" for="parent_password{{ $sfx }}">{{ __('Password') }}</label>
                <div id="parent_password_row{{ $sfx }}" hidden><button type="button" class="btn btn-outline-secondary mb-0" id="parent_password_open{{ $sfx }}"><i class="fa-solid fa-lock me-2"></i>{{ __('Change Password') }}</button></div>
                <input type="text" class="form-control @error('parent_password'.$sfx) is-invalid @enderror" id="parent_password{{ $sfx }}" name="parent_password{{ $sfx }}" value="{{ old('parent_password'.$sfx) }}" minlength="6" maxlength="100" placeholder="{{ __('Last 6 digits of the phone number') }}" autocomplete="off">
                @error('parent_password'.$sfx)<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
            </div>
          @endforeach
        </div>
      </div>

      <div class="card" id="services">
        <div class="tb-card-head">
          <div>
            <h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-house-chimney"></i>{{ __('Daycare services') }}</h2>
            <p class="tb-help mb-0">{{ __('Ticked services are charged every month. Leave the amount empty to use the default.') }}</p>
          </div>
        </div>
        <div class="card-body">
          @php
            $services = [
              'daycare' => [__('Daycare class (Mon–Fri)'), __('Default RM:fee', ['fee' => number_format($defaultDaycareFee, 2)])],
              'bath_lunch' => [__('Bath & lunch (Mon–Fri)'), __('Default RM:fee', ['fee' => number_format($defaultBathLunchFee, 2)])],
              ...collect(\App\Models\Student::foodServices())->except('bath_lunch')->map(fn ($n) => [$n.' '.__('(Mon–Fri)'), __('Type the price')])->all(),
              'transport' => [__('Transport'), __('Type the price')],
            ];
            $defaults = ['daycare' => $defaultDaycareFee, 'bath_lunch' => $defaultBathLunchFee];
          @endphp
          <div class="row g-3">
          @foreach ($services as $key => [$label, $hint])
            <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
              <div class="form-check form-switch ps-0 d-flex align-items-center">
                <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="{{ $key }}" name="{{ $key }}" value="1" data-service="{{ $key }}" @checked(old($key, $s->{$key} ?? false))>
                <label class="form-check-label mb-0 font-weight-bold d-flex align-items-center" for="{{ $key }}"><x-service-icon :service="$key" class="icon-sm me-2" />{{ $label }}</label>
              </div>
              <div class="mt-2" id="{{ $key }}_price">
                <label class="form-label text-xs mb-1" for="{{ $key }}_fee" id="{{ $key }}_fee_label">{{ __('Custom amount (RM / month)') }}</label>
                {{-- Daycare and Bath & lunch: empty = the default shown in the box. The others have no default: a saved 0 is shown as empty, to be typed. --}}
                @php $fee = old($key.'_fee', $s->{$key.'_fee'} ?? ''); @endphp
                <input type="number" step="0.01" min="0" class="form-control form-control-sm @error($key.'_fee') is-invalid @enderror" id="{{ $key }}_fee" name="{{ $key }}_fee" value="{{ ! isset($defaults[$key]) && (float) $fee == 0 ? '' : $fee }}" placeholder="{{ $hint }}" data-service-fee="{{ $key }}" data-default="{{ $defaults[$key] ?? 0 }}">
                @error($key.'_fee')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>
            </div></div>
          @endforeach
          </div>
          {{-- Allowed, but said out loud. --}}
          @foreach (['lunch' => __('Lunch'), 'bath' => __('Bath')] as $key => $name)
            <p class="text-xs text-warning mb-0 mt-3" data-double="{{ $key }}" hidden><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('This student will be charged for both Bath & Lunch and :service.', ['service' => $name]) }}</p>
          @endforeach
        </div>
      </div>

      @include('student._one_to_one')
      @if (\App\Models\SecondaryClass::ready())
        @include('student._secondary')
      @endif

      <div class="mt-4">@include('layouts.partials.class_clash')</div>
    </div>

    {{-- Summary with Back / Save: stays in view while scrolling on desktop, at the bottom on phones. --}}
    <div class="col-xl-4">
      <div class="card tb-summary-card">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Monthly fee summary') }}</h2></div>
        <div class="card-body">
          <div data-summary>
            <p class="h6 mb-0" data-sum-name>—</p>
            <p class="text-sm text-secondary mb-3" data-sum-info></p>
            <div class="tb-summary text-sm">
              @foreach (['daycare' => __('Daycare')] + \App\Models\Student::foodServices() + ['transport' => __('Transport'), 'classes' => __('1-to-1 classes'), 'secondary' => __('Secondary classes')] as $key => $label)
                <div data-sum-row="{{ $key }}" hidden><div class="d-flex justify-content-between gap-3"><span class="text-secondary">{{ $label }}</span><strong>RM <span data-sum-fee="{{ $key }}">0.00</span></strong></div></div>
              @endforeach
            </div>
            <div class="d-flex justify-content-between align-items-baseline border-top mt-2 pt-2"><span class="font-weight-bold">{{ __('Total') }}</span><span class="h5 mb-0">RM <span data-sum-total>0.00</span></span></div>
          </div>
          @if ($s)
            @if ($s->feeMissing('transport'))
              <p class="text-xs text-warning mb-0 mt-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('Transport is ticked but has no price.') }}</p>
            @endif
          @endif
          <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-3">
            <a href="{{ $s ? route('student.show', $s) : route('student.index') }}" class="btn btn-outline-secondary mb-0">{{ __('Back') }}</a>
            <button type="submit" class="btn btn-primary mb-0">{{ __('Save') }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>

@push('scripts')
<script>
  // Parent login: the username is the phone number and the password its last 6 digits, until something else is typed.
  document.querySelectorAll('[data-parent-login]').forEach(function (name) {
    var sfx = name.dataset.parentLogin, el = function (id) { return document.getElementById(id + sfx); };
    var phone = el('parent_contact'), pass = el('parent_password'), open = el('parent_password_open'), cancel = el('parent_password_cancel');
    function digits() { var d = phone.value.replace(/\D+/g, ''); return d.indexOf('60') === 0 ? d.slice(1) : d; }
    function usual() { var d = digits(), ok = d.length >= 9; return [ok ? d : '', ok ? d.slice(-6) : '']; }
    function saved() { return name.dataset.phone !== '' && digits() === name.dataset.phone; }   // this phone has its login already
    var hint = pass.placeholder, was = saved(), last = usual(), changing = was && pass.value !== '';
    function showPassword() {
      var button = saved() && !changing;
      pass.hidden = pass.disabled = button;   // disabled: not sent
      pass.required = saved() && changing;
      el('parent_password_row').hidden = !button;
      pass.placeholder = saved() ? '' : hint;
      cancel.hidden = !(saved() && changing);
    }
    phone.addEventListener('input', function () {
      var now = usual(), is = saved();
      if (is !== was) {   // another number: another login; the old number again: the saved login
        name.value = is ? name.dataset.saved : now[0];
        pass.value = is ? '' : now[1];
        changing = false;
      } else if (!is) {
        if (name.value === '' || name.value === last[0]) name.value = now[0];
        if (pass.value === '' || pass.value === last[1]) pass.value = now[1];
      }
      was = is; last = now;
      showPassword();
    });
    open.addEventListener('click', function () { changing = true; showPassword(); pass.focus(); });
    cancel.addEventListener('click', function () { changing = false; pass.value = ''; showPassword(); open.focus(); });
    if (!was) {
      name.value = name.value || last[0];
      pass.value = pass.value || last[1];
    }
    showPassword();
  });
  // "+ New school": type a name instead of picking one; Cancel goes back to the list with the school picked before.
  (function () {
    var button = document.getElementById('new-school-toggle'), input = document.getElementById('new_school');
    var list = document.getElementById('school_id'), picked = list.value;
    // Searchable list (same as Handling teacher). select2 shows its own box: hide / show that one too.
    var $list = (window.jQuery && jQuery.fn.select2) ? jQuery(list) : null;
    if ($list) {
      $list.select2({ width: '100%', allowClear: true, placeholder: list.dataset.placeholder })
        .on('select2:select select2:clear', function () { list.dispatchEvent(new Event('input', { bubbles: true })); list.dispatchEvent(new Event('change', { bubbles: true })); });
    }
    function box() { return $list ? $list.next('.select2-container')[0] : null; }
    if (box()) box().hidden = list.hidden;
    function tell() { if ($list) $list.trigger('change.select2'); ['input', 'change'].forEach(function (e) { list.dispatchEvent(new Event(e, { bubbles: true })); }); }
    button.addEventListener('click', function () {
      var typing = input.hidden;
      if (typing) picked = list.value;
      input.hidden = input.disabled = !typing;   // disabled: not sent
      input.value = '';
      list.hidden = typing;
      if (box()) box().hidden = typing;
      list.value = typing ? '' : picked;
      button.textContent = typing ? button.dataset.cancel : button.dataset.new;
      tell();
      typing ? input.focus() : ($list ? $list.select2('open') : list.focus());
    });
  })();
  // The price shows only when the service is on. No usual price (data-default 0): it must be typed.
  document.querySelectorAll('[data-service]').forEach(function (box) {
    var price = document.getElementById(box.id + '_fee'), typed = !parseFloat(price.dataset.default);
    document.getElementById(box.id + '_fee_label').classList.toggle('tb-required', typed);
    function update() {
      document.getElementById(box.id + '_price').hidden = price.disabled = !box.checked;   // off: not sent, the saved price is kept
      price.required = typed;
      price.min = typed ? '0.01' : '0';
    }
    box.addEventListener('change', function () { update(); if (box.checked && !price.value) price.focus(); });
    update();
  });
  // Made Inactive: ask about the unpaid bills of later months.
  (function () {
    var box = document.getElementById('later-bills'), status = document.getElementById('is_active');
    if (!box) return;
    function update() { box.hidden = status.value !== '0'; box.querySelector('select').disabled = box.hidden; }
    status.addEventListener('change', update);
    update();
  })();
  // Bath & Lunch together with Lunch or Bath: charged for both.
  (function () {
    var both = document.getElementById('bath_lunch');
    function update() {
      document.querySelectorAll('[data-double]').forEach(function (p) {
        var own = document.getElementById(p.dataset.double);
        p.hidden = !(own && own.checked && both.checked);
      });
    }
    document.getElementById('services').addEventListener('change', update);
    update();
  })();
  // Live monthly fee: ticked services (custom amount or default) + 1-to-1 classes kept + new class rows.
  (function () {
    function money(v) { return (Math.round(v * 100) / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function val(id) { var e = document.getElementById(id); return e ? e.value.trim() : ''; }
    function put(key, text) { document.querySelectorAll('[data-sum-' + key + ']').forEach(function (e) { e.textContent = text || '—'; }); }
    function sum() {
      var services = 0, classes = 0, fees = {};
      document.querySelectorAll('[data-service]').forEach(function (box) {
        if (!box.checked) return;
        var input = document.querySelector('[data-service-fee="' + box.dataset.service + '"]'), v = parseFloat(input.value);
        if (isNaN(v)) v = parseFloat(input.dataset.default) || 0;
        services += v;
        fees[box.dataset.service] = v;
      });
      document.querySelectorAll('[data-existing-fee]').forEach(function (c) { classes += parseFloat(c.dataset.existingFee) || 0; });
      document.querySelectorAll('[data-class-row]').forEach(function (r) { classes += parseFloat(r.dataset.total) || 0; });
      if (classes > 0) fees.classes = classes;
      var secondary = 0;
      document.querySelectorAll('[data-secondary-fee]').forEach(function (c) { if (c.checked === (c.dataset.mode === 'join')) secondary += parseFloat(c.dataset.secondaryFee) || 0; });
      document.querySelectorAll('[data-sec-row] [data-f="monthly_fee"]').forEach(function (i) { secondary += parseFloat(i.value) || 0; });
      if (secondary > 0) fees.secondary = secondary;
      document.querySelectorAll('[data-sum-row]').forEach(function (row) {
        var fee = fees[row.dataset.sumRow];
        row.hidden = fee === undefined;
        row.querySelector('[data-sum-fee]').textContent = money(fee || 0);
      });
      // Level, status and (superadmin) branch in one line.
      var status = document.getElementById('is_active').selectedOptions[0];
      var branch = document.querySelector('#branch_id, [data-summary-name="branch_id"]');
      put('name', val('name'));
      var lvl = document.getElementById('level');
      put('info', [lvl.value && lvl.selectedOptions[0].text.trim(), status.text.trim(),
        branch && (branch.selectedOptions ? branch.selectedOptions[0] && branch.selectedOptions[0].text.trim() : branch.value)].filter(Boolean).join(' · '));
      put('total', money(services + classes + secondary));
    }
    document.getElementById('student-form').addEventListener('input', sum);
    document.getElementById('student-form').addEventListener('change', sum);
    document.addEventListener('tb-fees', sum);
    sum();
  })();
</script>
@endpush
@endsection
