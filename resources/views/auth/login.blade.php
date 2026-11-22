<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/png" href="{{ asset('logo.jpg') }}">
  <title>{{ __('Log in') }} · {{ __('Pusat Tuisyen Think Bright') }}</title>
  <script>
    (function () {
      var theme = 'light';
      try { theme = localStorage.getItem('tb-theme') || 'light'; } catch (e) {}
      document.documentElement.setAttribute('data-theme', theme);
    })();
  </script>
  <link href="https://fonts.googleapis.com/css?family=Open+Sans:300,400,600,700" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
  <link rel="stylesheet" href="{{ asset('css/soft-ui-dashboard.css') }}">
  <link rel="stylesheet" href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/thinkbright.css') }}?v={{ filemtime(public_path('css/thinkbright.css')) }}">
  <style>
    body { min-height: 100vh; background: #fff !important; }
    .tb-login { min-height: 100vh; }
    .tb-brand {
      position: relative; overflow: hidden; color: var(--tb-on-gold);
      background: linear-gradient(140deg, #F6D697 0%, var(--tb-gold) 45%, var(--tb-gold-deep) 100%);
    }
    .tb-brand h2, .tb-brand p { color: var(--tb-on-gold) !important; }
    .tb-brand::before, .tb-brand::after {
      content: ""; position: absolute; border-radius: 50%; background: rgba(255,255,255,.18);
    }
    .tb-brand::before { width: 420px; height: 420px; top: -120px; right: -140px; }
    .tb-brand::after { width: 300px; height: 300px; bottom: -110px; left: -90px; }
    .tb-brand-inner { position: relative; z-index: 1; max-width: 420px; }
    .tb-logo-box { background: #fff; border-radius: 1rem; padding: .75rem 1.25rem; display: inline-block; box-shadow: 0 10px 30px rgba(0,0,0,.15); }
    .tb-logo-box img { max-height: 72px; }
    .tb-feature { display: flex; align-items: center; gap: .75rem; margin-bottom: .9rem; font-size: .95rem; }
    .tb-feature i { width: 36px; height: 36px; border-radius: .6rem; display: inline-flex; align-items: center; justify-content: center; background: rgba(255,255,255,.55); color: var(--tb-on-gold); }
    .tb-form-wrap { max-width: 420px; width: 100%; }
    .tb-input-icon { position: relative; }
    .tb-input-icon > i { position: absolute; left: .9rem; top: 50%; transform: translateY(-50%); color: #8392ab; pointer-events: none; }
    .tb-input-icon > .form-control { padding-left: 2.5rem; height: 46px; }
    .tb-eye { position: absolute; right: .6rem; top: 50%; transform: translateY(-50%); border: 0; background: none; color: #8392ab; padding: .25rem .4rem; }
    .tb-captcha { display: flex; gap: .5rem; align-items: center; }
    .tb-captcha img { height: 46px; width: 165px; border-radius: .5rem; border: 1px solid #d2d6da; background: #fff; flex-shrink: 0; }
    .tb-captcha .btn { height: 46px; width: 46px; padding: 0; margin: 0; flex-shrink: 0; }
    .tb-login .form-control.is-invalid { border-color: #fd5c70; }
    #captcha { text-transform: uppercase; letter-spacing: .15em; }
    #captcha::placeholder { text-transform: none; letter-spacing: normal; }
    .tb-mobile-logo img { max-height: 64px; }
    .tb-foot a { color: inherit; }
    [data-theme="dark"] body { background: #14110c !important; }
    [data-theme="dark"] .tb-panel { background: #14110c; color: #d1d5db; }
    [data-theme="dark"] .tb-captcha img { border-color: #4a4234; }
    [data-theme="dark"] .tb-mobile-logo img { background: #fff; border-radius: .75rem; padding: 4px 10px; }
  </style>
</head>
<body>
  <div class="container-fluid p-0">
    <div class="row g-0 tb-login">
      {{-- Brand panel (desktop only) --}}
      <div class="col-lg-6 d-none d-lg-flex tb-brand align-items-center justify-content-center p-5">
        <div class="tb-brand-inner">
          <div class="tb-logo-box mb-4"><img src="{{ asset('logo.png') }}" alt="Think Bright"></div>
          <h2 class="font-weight-bolder mb-2">{{ __('Pusat Tuisyen Think Bright') }}</h2>
          <p class="mb-5" style="opacity:.85">{{ __('Daycare, tuition and 1-to-1 classes, all in one place.') }}</p>
          <div class="tb-feature"><i class="fa-solid fa-child-reaching"></i><span>{{ __('Daycare enrolment, timetable and monthly fees') }}</span></div>
          <div class="tb-feature"><i class="fa-solid fa-chalkboard-user"></i><span>{{ __('1-to-1 classes and teacher commission') }}</span></div>
          <div class="tb-feature"><i class="fa-solid fa-plane-departure"></i><span>{{ __('Leave applications and approvals') }}</span></div>
        </div>
      </div>

      {{-- Form panel --}}
      <div class="col-lg-6 d-flex flex-column tb-panel">
        <div class="d-flex justify-content-end align-items-center gap-3 p-3 tb-foot text-sm">
          @foreach (\App\Http\Middleware\SetLocale::LOCALES as $code => $label)
            <a href="{{ route('locale.switch', $code) }}" class="{{ app()->getLocale() === $code ? 'font-weight-bold text-primary' : 'text-secondary' }}">{{ $label }}</a>
          @endforeach
          <button type="button" class="btn btn-link text-secondary p-0 m-0" data-theme-toggle aria-label="{{ __('Toggle light/dark mode') }}">
            <i class="fa-solid fa-moon tb-icon-dark"></i><i class="fa-solid fa-sun tb-icon-light"></i>
          </button>
        </div>

        <div class="flex-grow-1 d-flex align-items-center justify-content-center px-4 pb-5">
          <div class="tb-form-wrap">
            <div class="text-center d-lg-none mb-4 tb-mobile-logo">
              <img src="{{ asset('logo.png') }}" alt="Think Bright">
            </div>

            <h3 class="font-weight-bolder text-primary mb-1">{{ __('Welcome back') }}</h3>
            <p class="text-secondary mb-4">{{ __('Log in with your username and password.') }}</p>

            @if ($errors->any())
              <div class="alert alert-danger text-white text-sm py-2 px-3" role="alert">
                <i class="fa-solid fa-circle-exclamation me-1"></i>{{ $errors->first() }}
              </div>
            @endif

            <form method="POST" action="{{ route('login') }}" novalidate>
              @csrf

              <label class="form-label" for="username">{{ __('Username') }}</label>
              <div class="tb-input-icon mb-3">
                <i class="fa-solid fa-user"></i>
                <input id="username" type="text" name="username" value="{{ old('username') }}"
                       class="form-control @error('username') is-invalid @enderror"
                       placeholder="{{ __('Enter your username') }}" required autocomplete="username"
                       @if (! old('username')) autofocus @endif>
              </div>

              <label class="form-label" for="password">{{ __('Password') }}</label>
              <div class="tb-input-icon mb-3">
                <i class="fa-solid fa-lock"></i>
                <input id="password" type="password" name="password"
                       class="form-control @error('password') is-invalid @enderror"
                       placeholder="{{ __('Enter your password') }}" required autocomplete="current-password">
                <button type="button" class="tb-eye" id="toggle-password" aria-label="{{ __('Show password') }}" aria-pressed="false">
                  <i class="fa-solid fa-eye"></i>
                </button>
              </div>

              <label class="form-label" for="captcha">{{ __('Security code') }}</label>
              <div class="tb-captcha mb-1">
                <img src="{{ route('captcha') }}?t={{ microtime(true) }}" id="captcha-img" alt="{{ __('Security code picture') }}" width="165" height="46">
                <button type="button" class="btn btn-outline-secondary" id="captcha-refresh" title="{{ __('New code') }}" aria-label="{{ __('New code') }}">
                  <i class="fa-solid fa-rotate"></i>
                </button>
              </div>
              <div class="tb-input-icon mb-1">
                <i class="fa-solid fa-shield-halved"></i>
                <input id="captcha" type="text" name="captcha" maxlength="10"
                       class="form-control @error('captcha') is-invalid @enderror"
                       placeholder="{{ __('Type the 5 characters above') }}" required autocomplete="off" autocapitalize="characters" spellcheck="false"
                       @if (old('username')) autofocus @endif>
              </div>
              <p class="text-xs text-secondary mb-4">{{ __('Not case-sensitive. Can\'t read it? Tap the refresh button for a new code.') }}</p>

              <button type="submit" class="btn bg-gradient-primary w-100 mb-0" style="height:46px">
                <i class="fa-solid fa-right-to-bracket me-2"></i>{{ __('Log in') }}
              </button>
            </form>

            <p class="text-center text-xs text-secondary mt-4 mb-0">© {{ date('Y') }} {{ __('Pusat Tuisyen Think Bright') }}</p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    (function () {
      var img = document.getElementById('captcha-img');
      var input = document.getElementById('captcha');
      document.getElementById('captcha-refresh').addEventListener('click', function () {
        img.src = @json(route('captcha')) + '?t=' + Date.now();
        input.value = '';
        input.focus();
      });

      var pwd = document.getElementById('password');
      var eye = document.getElementById('toggle-password');
      eye.addEventListener('click', function () {
        var show = pwd.type === 'password';
        pwd.type = show ? 'text' : 'password';
        eye.setAttribute('aria-pressed', show ? 'true' : 'false');
        eye.setAttribute('aria-label', show ? @json(__('Hide password')) : @json(__('Show password')));
        eye.firstElementChild.className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
      });

      document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
          document.documentElement.setAttribute('data-theme', next);
          try { localStorage.setItem('tb-theme', next); } catch (e) {}
        });
      });
    })();
  </script>
</body>
</html>
