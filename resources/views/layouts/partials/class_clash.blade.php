{{-- Time clash warning from App\Support\ClassClash, with a "Save anyway" tick box. Params: $who (optional heading). --}}
@if ($errors->clash->any())
  <div class="alert tb-alert tb-alert-warning d-block mb-3" role="alert">
    <strong><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ $who ?? __('Time clash') }}</strong>
    <ul class="mb-2 ps-3 text-sm">
      @foreach ($errors->clash->all() as $line)
        <li>{{ $line }}</li>
      @endforeach
    </ul>
    <div class="form-check mb-0">
      <input class="form-check-input" type="checkbox" id="confirm_clash" name="confirm_clash" value="1">
      <label class="form-check-label fw-bold" for="confirm_clash">{{ __('I know, save anyway') }}</label>
    </div>
  </div>
@endif
