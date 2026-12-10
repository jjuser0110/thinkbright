{{-- Sign-in page in the same look as the app (Soft UI card, Open Sans). Same fields, same route. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ __('Log in') }} · {{ __('Tuition Management System') }}</title>
  <link rel="icon" type="image/png" href="{{ asset('tms-icon.png') }}">
  <script>
    (function () { var t = 'light'; try { t = localStorage.getItem('tb-theme') || 'light'; } catch (e) {} document.documentElement.setAttribute('data-theme', t); })();
  </script>
  <link href="https://fonts.googleapis.com/css?family=Open+Sans:300,400,600,700" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="{{ asset('css/soft-ui-dashboard.css') }}">
  <link rel="stylesheet" href="{{ asset('css/thinkbright.css') }}?v={{ filemtime(public_path('css/thinkbright.css')) }}">
  <style>
    .tb-login { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem 1rem; }
    .tb-login-card { width: 100%; max-width: 420px; }
    .tb-login-logo { width: 100%; max-width: 260px; border-radius: 16px; }
    .tb-pw-toggle { position: absolute; right: .5rem; top: 50%; transform: translateY(-50%); background: none; border: 0; color: var(--tb-text-faint); padding: .25rem .4rem; }
    .tb-pw-toggle:hover { color: var(--tb-primary); }
  </style>
</head>
<body class="bg-gray-100">
  <main class="tb-login">
    <div class="tb-login-card">
      <div class="card">
        <div class="card-body p-4 p-sm-5">
          <div class="text-center mb-4">
            <img src="{{ asset('tms-logo.png') }}" alt="" class="tb-login-logo">
            <h1 class="tb-page-title mt-3">{{ __('Tuition Management System') }}</h1>
          </div>

          {{-- Session status (e.g. after a password reset) --}}
          @if (session('status'))
            <x-alert type="success" :dismissible="false">{{ session('status') }}</x-alert>
          @endif

          {{-- Validation errors --}}
          @if ($errors->any())
            <x-alert type="danger" :dismissible="false">
              <div class="fw-bold">{{ __('Whoops! Something went wrong.') }}</div>
              @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
              @endforeach
            </x-alert>
          @endif

          <form method="POST" action="{{ route('login') }}">
            @csrf

            <x-field name="username" :label="__('Username')">
              <input id="username" class="form-control" type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="username">
            </x-field>

            <x-field :label="__('Password')" for="password">
              <div class="position-relative">
                <input id="password" class="form-control pe-5" type="password" name="password" required autocomplete="current-password">
                <button type="button" class="tb-pw-toggle" data-pw-toggle aria-label="{{ __('Show password') }}" title="{{ __('Show password') }}"><i class="fa-solid fa-eye"></i></button>
              </div>
            </x-field>

            <button type="submit" class="btn bg-gradient-primary w-100 mt-2 mb-0">{{ __('Log in') }}</button>
          </form>
        </div>
      </div>

      {{-- Language --}}
      <div class="text-center mt-3 text-sm">
        <i class="fa-solid fa-globe me-1 text-secondary"></i>
        @foreach (\App\Http\Middleware\SetLocale::LOCALES as $code => $label)
          @if (! $loop->first)<span class="text-secondary mx-1">·</span>@endif
          <a href="{{ route('locale.switch', $code) }}" class="{{ app()->getLocale() === $code ? 'fw-bold text-dark' : 'text-secondary' }}">{{ $label }}</a>
        @endforeach
      </div>
    </div>
  </main>

  <script>
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = document.getElementById('password');
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.querySelector('i').className = 'fa-solid ' + (show ? 'fa-eye-slash' : 'fa-eye');
      });
    });
    // One tap only: the button waits while signing in.
    document.querySelector('form').addEventListener('submit', function (e) {
      var btn = e.target.querySelector('button[type="submit"]');
      setTimeout(function () { btn.disabled = true; btn.classList.add('tb-busy'); }, 0);
    });
  </script>
</body>
</html>
