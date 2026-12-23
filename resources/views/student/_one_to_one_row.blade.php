{{-- One new 1-to-1 class row in the student form (same look as a secondary class row). $i = row index, $row = old input. --}}
@php $days = array_map('intval', $row['days'] ?? []); @endphp
<div class="border rounded-3 p-3 mb-3" data-class-row>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <span class="text-sm"><span class="badge bg-gradient-primary me-1">{{ __('New 1-to-1 class') }}</span><span data-class-label></span></span>
    <span class="d-flex gap-2 align-items-center">
      <button type="button" class="btn btn-sm bg-gradient-info mb-0" data-pick-calendar><i class="fa-regular fa-calendar me-1"></i>{{ __('Pick on calendar') }}</button>
      <button type="button" class="btn btn-link text-danger btn-sm mb-0 px-0" data-remove-class title="{{ __('Remove') }}"><i class="fa-solid fa-xmark"></i></button>
    </span>
  </div>
  <div class="row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Subject') }}</label>
      <input type="text" class="form-control form-control-sm" name="new_classes[{{ $i }}][subject]" value="{{ $row['subject'] ?? '' }}" maxlength="100" placeholder="{{ __('e.g. Maths') }}">
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Teacher') }}</label>
      <select class="form-select form-select-sm" name="new_classes[{{ $i }}][teacher_id]">
        <option value="">{{ __('-- Select Teacher --') }}</option>
        @foreach ($teachers as $t)
          <option value="{{ $t->id }}" @selected(($row['teacher_id'] ?? '') == $t->id)>{{ $t->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Start') }} <span class="text-secondary">· 1h30</span></label>
      <input type="time" class="form-control form-control-sm" name="new_classes[{{ $i }}][start_time]" value="{{ $row['start_time'] ?? '' }}">
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1 tb-required">{{ __('Start date') }}</label>
      <input type="date" class="form-control form-control-sm" name="new_classes[{{ $i }}][start_date]" value="{{ $row['start_date'] ?? now()->toDateString() }}">
    </div>
    <div class="col-12">
      <span class="text-xs me-2 tb-required">{{ __('Days') }}</span>
      @foreach (\App\Models\OneToOneClass::DAYS as $d => $name)
        <label class="text-sm me-2 mb-0"><input type="checkbox" name="new_classes[{{ $i }}][days][]" value="{{ $d }}" @checked(in_array($d, $days, true))> {{ __(substr($name, 0, 3)) }}</label>
      @endforeach
    </div>
  </div>
  {{-- Fee box: same in 1-to-1 and secondary rows. --}}
  <div class="row g-2 align-items-end bg-gray-100 rounded-3 p-2 mx-0 mt-2" data-fee-box>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1">{{ __('Fee per lesson (RM)') }}</label>
      <input type="number" step="0.01" min="0" class="form-control form-control-sm" data-per-lesson value="{{ isset($row['monthly_fee']) && $row['monthly_fee'] !== '' ? number_format((float) $row['monthly_fee'] / $oneToOneLessons, 2, '.', '') : number_format($defaultOneToOneFee / $oneToOneLessons, 2, '.', '') }}">
    </div>
    <div class="col-md-3">
      <label class="form-label text-xs mb-1">{{ __('Fee (RM / month)') }} <span class="text-secondary">· {{ __('each day') }}</span></label>
      <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="new_classes[{{ $i }}][monthly_fee]" data-month-fee value="{{ $row['monthly_fee'] ?? number_format($defaultOneToOneFee, 2, '.', '') }}">
    </div>
    <div class="col-md-2">
      <label class="form-label text-xs mb-1">{{ __('Teacher commission (%)') }}</label>
      <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="new_classes[{{ $i }}][commission_percent]" data-commission value="{{ $row['commission_percent'] ?? \App\Models\Setting::oneToOneCommission() }}">
    </div>
    <div class="col-md-4 text-xs lh-sm" data-fee-preview></div>
  </div>
</div>
