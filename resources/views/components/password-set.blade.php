{{-- A person's password on the admin / teacher form. New person: a required field. Existing person: a
     "Change Password" button that opens the field; Cancel closes and empties it (nothing is sent, so it stays as it was). --}}
@props(['editing' => false])
@php $open = ! $editing || $errors->has('password'); @endphp
@if ($editing)<button type="button" class="btn btn-link btn-sm p-0 mb-0 float-end" id="password-cancel" @unless ($open) hidden @endunless>{{ __('Cancel') }}</button>@endif
<label class="form-label {{ $open ? 'tb-required' : '' }}" for="password" id="password-label">{{ $editing && $open ? __('New password') : __('Password') }}</label>
@if ($editing)
  <div id="password-open-row" @if ($open) hidden @endif>
    <button type="button" class="btn btn-outline-secondary mb-0" id="password-open"><i class="fa-solid fa-lock me-2"></i>{{ __('Change Password') }}</button>
  </div>
@endif
<input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" minlength="8" maxlength="100" required autocomplete="new-password" @unless ($open) hidden disabled @endunless>
@error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
@if ($editing)
  @push('scripts')
    <script>
      (function () {
        var $ = function (id) { return document.getElementById(id); }, input = $('password');
        function show(open) {
          input.hidden = input.disabled = !open;   // disabled: not sent
          input.value = '';
          input.classList.remove('is-invalid');
          $('password-open-row').hidden = open;
          $('password-cancel').hidden = !open;
          $('password-label').textContent = open ? @json(__('New password')) : @json(__('Password'));
          $('password-label').classList.toggle('tb-required', open);
          (open ? input : $('password-open')).focus();
        }
        $('password-open').addEventListener('click', function () { show(true); });
        $('password-cancel').addEventListener('click', function () { show(false); });
      })();
    </script>
  @endpush
@endif
