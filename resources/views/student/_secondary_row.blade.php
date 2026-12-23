{{-- One secondary class row in the student form (same look as a 1-to-1 row): join a class picked on the calendar, or start a new one. $i = row index, $row = old input. --}}
<div class="border rounded-3 p-3 mb-3" data-sec-row>
  <input type="hidden" name="new_secondary[{{ $i }}][class_id]" value="{{ $row['class_id'] ?? '' }}" data-sec-class>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <span class="text-sm" data-sec-label></span>
    <span class="d-flex gap-2 align-items-center">
      <button type="button" class="btn btn-sm bg-gradient-info mb-0" data-sec-pick-open><i class="fa-regular fa-calendar me-1"></i>{{ __('Pick on calendar') }}</button>
      <button type="button" class="btn btn-link text-danger btn-sm mb-0 px-0" data-sec-remove title="{{ __('Remove') }}"><i class="fa-solid fa-xmark"></i></button>
    </span>
  </div>
  <div class="row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Subject') }}</label>
      <input type="text" class="form-control form-control-sm" name="new_secondary[{{ $i }}][subject]" value="{{ $row['subject'] ?? '' }}" maxlength="100" placeholder="{{ __('e.g. Maths') }}" data-f="subject">
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Teacher') }}</label>
      <select class="form-select form-select-sm" name="new_secondary[{{ $i }}][teacher_id]" data-f="teacher_id">
        <option value="">{{ __('-- Select Teacher --') }}</option>
        @foreach ($teachers as $t)
          <option value="{{ $t->id }}" @selected(($row['teacher_id'] ?? '') == $t->id)>{{ $t->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Start') }} <span class="text-secondary">· 2h</span></label>
      <input type="time" class="form-control form-control-sm" name="new_secondary[{{ $i }}][start_time]" value="{{ $row['start_time'] ?? '' }}" data-f="start_time">
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Form') }}</label>
      <select class="form-select form-select-sm" name="new_secondary[{{ $i }}][level]" data-f="level">
        @foreach (\App\Models\SecondaryClass::LEVELS as $key => [$name, $seats])
          <option value="{{ $key }}" @selected(($row['level'] ?? 'form1') === $key)>{{ $name }} · {{ __(':n seats', ['n' => $seats]) }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-12">
      <span class="text-xs me-2 tb-required">{{ __('Day') }}</span>
      @foreach (\App\Models\OneToOneClass::DAYS as $n => $name)
        <label class="text-sm me-2 mb-0"><input type="checkbox" name="new_secondary[{{ $i }}][day]" value="{{ $n }}" data-f="day" @checked((int) ($row['day'] ?? 0) === $n)> {{ __(substr($name, 0, 3)) }}</label>
      @endforeach
    </div>
  </div>
  {{-- Fee box: same in 1-to-1 and secondary rows. --}}
  <div class="row g-2 align-items-end bg-gray-100 rounded-3 p-2 mx-0 mt-2">
    <div class="col-md-3">
      <label class="form-label text-xs mb-1">{{ __('Fee per lesson (RM)') }}</label>
      <input type="number" step="0.01" min="0" class="form-control form-control-sm" data-sec-per data-f="per_lesson">
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Fee (RM / month)') }} <span class="text-secondary">· {{ __('each student') }}</span></label>
      <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="new_secondary[{{ $i }}][monthly_fee]" value="{{ $row['monthly_fee'] ?? $defaultSecondaryFee }}" data-f="monthly_fee">
    </div>
    <div class="col-md-2">
      <label class="form-label text-xs mb-1">{{ __('Teacher commission (%)') }}</label>
      <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="new_secondary[{{ $i }}][commission_percent]" value="{{ $row['commission_percent'] ?? \App\Models\Setting::oneToOneCommission() }}" data-f="commission_percent">
    </div>
    <div class="col-md-4 text-xs lh-sm" data-sec-preview></div>
  </div>
</div>
