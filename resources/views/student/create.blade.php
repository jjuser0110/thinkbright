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
              <label class="form-label" for="school_id">{{ __('School') }}</label>
              <select id="school_id" name="school_id" class="form-select">
                <option value="">{{ __('-- Select School --') }}</option>
                @foreach ($school as $sc)
                  <option value="{{ $sc->id }}" data-transport="{{ $sc->transport_fee }}" @selected(old('school_id', $s->school_id ?? null) == $sc->id)>{{ $sc->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="level">{{ __('Level') }}</label>
              <input type="number" min="0" class="form-control" id="level" name="level" value="{{ old('level', $s->level ?? '') }}" placeholder="1-6">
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
          </div>
        </div>
      </div>

      <div class="card" id="parents">
        <div class="tb-card-head"><h2 class="tb-card-title tb-section-title"><i class="fa-solid fa-user-group"></i>{{ __('Parents') }}</h2></div>
        <div class="card-body">
          @foreach (['' => __('Parent 1'), '_2' => __('Parent 2')] as $sfx => $title)
            <p class="tb-overline mb-2 {{ $sfx ? 'mt-3' : '' }}">{{ $title }}</p>
            <div class="row g-3">
              <div class="col-md-5">
                <label class="form-label" for="parent_name{{ $sfx }}">{{ __('Name') }}</label>
                <input type="text" class="form-control" id="parent_name{{ $sfx }}" name="parent_name{{ $sfx }}" value="{{ old('parent_name'.$sfx, $s?->{'parent_name'.$sfx}) }}" autocomplete="off">
              </div>
              <div class="col-md-3">
                <label class="form-label" for="parent_relation{{ $sfx }}">{{ __('Relationship') }}</label>
                <input type="text" class="form-control" id="parent_relation{{ $sfx }}" name="parent_relation{{ $sfx }}" value="{{ old('parent_relation'.$sfx, $s?->{'parent_relation'.$sfx}) }}" autocomplete="off">
              </div>
              <div class="col-md-4">
                <label class="form-label" for="parent_contact{{ $sfx }}">{{ __('Contact No') }}</label>
                <input type="text" class="form-control" id="parent_contact{{ $sfx }}" name="parent_contact{{ $sfx }}" value="{{ old('parent_contact'.$sfx, $s?->{'parent_contact'.$sfx}) }}" autocomplete="off">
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
              'bath_lunch' => [__('Bath & lunch'), __('Default RM:fee', ['fee' => number_format($defaultBathLunchFee, 2)])],
              'transport' => [__('Transport'), __("Default: school's transport fee")],
            ];
          @endphp
          @foreach ($services as $key => [$label, $hint])
            <div class="border rounded-3 p-3 mb-3">
              <div class="form-check form-switch ps-0 d-flex align-items-center">
                <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="{{ $key }}" name="{{ $key }}" value="1" data-service="{{ $key }}" @checked(old($key, $s->{$key} ?? false))>
                <label class="form-check-label mb-0 font-weight-bold d-flex align-items-center" for="{{ $key }}"><x-service-icon :service="$key" class="icon-sm me-2" />{{ $label }}</label>
              </div>
              <div class="mt-2">
                <label class="form-label text-xs mb-1" for="{{ $key }}_fee">{{ __('Custom amount (RM / month)') }}</label>
                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="{{ $key }}_fee" name="{{ $key }}_fee" value="{{ old($key.'_fee', $s->{$key.'_fee'} ?? '') }}" placeholder="{{ $hint }}" data-service-fee="{{ $key }}" data-default="{{ ['daycare' => $defaultDaycareFee, 'bath_lunch' => $defaultBathLunchFee, 'transport' => 0][$key] }}" @if ($key === 'transport') data-transport-input @endif>
              </div>
              @if ($key === 'bath_lunch')
                {{-- Usual lunch days; all ticked = every weekday. A change for one date is made on the Lunch page. --}}
                @php $lunchDays = array_map('intval', old('lunch_days', $s?->lunch_days ?: [1, 2, 3, 4, 5])); @endphp
                <div class="mt-2">
                  <span class="form-label text-xs mb-1 d-block">{{ __('Usual lunch days') }}</span>
                  @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri'] as $num => $short)
                    <label class="me-2 text-sm"><input type="checkbox" name="lunch_days[]" value="{{ $num }}" @checked(in_array($num, $lunchDays, true))> {{ __($short) }}</label>
                  @endforeach
                </div>
              @endif
            </div>
          @endforeach
        </div>
      </div>

      @include('student._one_to_one')

      <div class="mt-4">@include('layouts.partials.class_clash')</div>
    </div>

    {{-- Monthly fee summary with Back / Save: stays in view while scrolling on desktop, at the bottom on phones. --}}
    <div class="col-xl-4">
      <div class="card tb-summary-card">
        <div class="tb-card-head"><h2 class="tb-card-title">{{ __('Monthly fee summary') }}</h2></div>
        <div class="card-body">
          <div class="text-sm" data-summary>
            <p class="tb-overline mb-2">{{ __('Monthly fee') }}</p>
            <div class="d-flex justify-content-between"><span>{{ __('Daycare services') }}</span><span>RM <span data-sum-services>0.00</span></span></div>
            <div class="d-flex justify-content-between"><span>{{ __('1-to-1 classes') }}</span><span>RM <span data-sum-classes>0.00</span></span></div>
            <div class="d-flex justify-content-between border-top mt-2 pt-2"><strong>{{ __('Total') }}</strong><strong>RM <span data-sum-total>0.00</span></strong></div>
            <p class="tb-help mb-0">{{ __('Updates as you fill in the form. Before cancelled lessons and days off.') }}</p>
          </div>
          @if ($s)
            @if ($s->transportFeeMissing())
              <p class="text-xs text-warning mb-0 mt-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('Transport is ticked but this school has no transport fee set.') }}</p>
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
  // Show the selected school's transport fee as the placeholder for the transport amount.
  (function () {
    var school = document.getElementById('school_id');
    var input = document.querySelector('[data-transport-input]');
    function update() {
      var fee = school.selectedOptions[0] && school.selectedOptions[0].dataset.transport;
      input.placeholder = fee ? @json(__('Default RM')) + parseFloat(fee).toFixed(2) + ' (' + school.selectedOptions[0].text + ')' : @json(__('School has no transport fee set'));
    }
    school.addEventListener('change', update);
    update();
  })();
  // Live monthly fee: ticked services (custom amount or default) + 1-to-1 classes kept + new class rows.
  (function () {
    function money(v) { return (Math.round(v * 100) / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function sum() {
      var services = 0, classes = 0;
      document.querySelectorAll('[data-service]').forEach(function (box) {
        if (!box.checked) return;
        var input = document.querySelector('[data-service-fee="' + box.dataset.service + '"]'), v = parseFloat(input.value);
        if (isNaN(v)) {
          v = parseFloat(input.dataset.default) || 0;
          if (box.dataset.service === 'transport') { var o = document.getElementById('school_id').selectedOptions[0]; v = o ? (parseFloat(o.dataset.transport) || 0) : 0; }
        }
        services += v;
      });
      document.querySelectorAll('[data-existing-fee]').forEach(function (c) { classes += parseFloat(c.dataset.existingFee) || 0; });
      document.querySelectorAll('[data-class-row]').forEach(function (r) { classes += parseFloat(r.dataset.total) || 0; });
      document.querySelectorAll('[data-sum-services]').forEach(function (e) { e.textContent = money(services); });
      document.querySelectorAll('[data-sum-classes]').forEach(function (e) { e.textContent = money(classes); });
      document.querySelectorAll('[data-sum-total]').forEach(function (e) { e.textContent = money(services + classes); });
    }
    document.getElementById('student-form').addEventListener('input', sum);
    document.getElementById('student-form').addEventListener('change', sum);
    document.addEventListener('tb-fees', sum);
    sum();
  })();
</script>
@endpush
@endsection
