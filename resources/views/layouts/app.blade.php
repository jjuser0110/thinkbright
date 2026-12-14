<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  @php
    // Each branch can trade under its own name; the superadmin viewing all branches sees the default name.
    $appName = auth()->check() ? (\App\Support\BranchContext::current()?->displayName() ?? \App\Models\Branch::DEFAULT_DISPLAY_NAME) : \App\Models\Branch::DEFAULT_DISPLAY_NAME;
  @endphp
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <link rel="icon" type="image/png" href="{{ asset('tms-icon.png') }}">
  <title>@hasSection('title')@yield('title') · @endif{{ __('Tuition Management System') }}</title>
  {{-- Apply the saved theme before paint so dark mode does not flash white. --}}
  <script>
    (function () {
      var theme = 'light';
      try { theme = localStorage.getItem('tb-theme') || 'light'; } catch (e) {}
      document.documentElement.setAttribute('data-theme', theme);
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('css/nucleo-icons.css') }}">
  <link rel="stylesheet" href="{{ asset('css/nucleo-svg.css') }}">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="{{ asset('css/soft-ui-dashboard.css') }}">
  <link rel="stylesheet" href="{{ asset('css/select2.min.css') }}">
  <link rel="stylesheet" href="{{ asset('css/thinkbright.css') }}?v={{ filemtime(public_path('css/thinkbright.css')) }}">
  <script src="{{ asset('js/jquery-3.4.1.min.js') }}"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/1.3.2/jspdf.min.js"></script>
  @stack('styles')
</head>

<body class="g-sidenav-show bg-gray-100">
  @include('layouts.partials.sidebar')

  <main class="main-content position-relative max-height-vh-100 h-100">
    @include('layouts.partials.topbar')

    <div class="container-fluid py-4">
      @php $pageBody = $__env->yieldContent('body'); @endphp
      {{-- Tabs for pages that share one sidebar entry (see App\Support\Ui::tabGroups): drawn under the page header
           by x-page-header; pages without that header get them here. --}}
      @unless (str_contains($pageBody, 'tb-page-header'))
        <x-page-tabs :tabs="\App\Support\Ui::currentTabs(auth()->user())" class="no-print" />
      @endunless
      @include('layouts.flash-message')
      {!! $pageBody !!}
    </div>
  </main>
  {{-- Dark backdrop behind the sidebar drawer on tablets and phones; tapping it closes the drawer. --}}
  <div class="tb-sidenav-overlay" data-sidenav-close aria-hidden="true"></div>

  <script src="{{ asset('js/core/popper.min.js') }}"></script>
  <script src="{{ asset('js/core/bootstrap.min.js') }}"></script>
  <script src="{{ asset('js/plugins/perfect-scrollbar.min.js') }}"></script>
  <script src="{{ asset('js/plugins/smooth-scrollbar.min.js') }}"></script>
  <script src="{{ asset('js/plugins/chartjs.min.js') }}"></script>
  <script src="{{ asset('js/select2.min.js') }}"></script>
  <script src="{{ asset('js/soft-ui-dashboard.min.js?v=1.0.3') }}"></script>
  <script>
    // Light / dark toggle
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('tb-theme', next); } catch (e) {}
      });
    });
    // Ask before following any link or submitting any form marked data-confirm
    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-confirm]');
      if (el && el.tagName !== 'FORM' && !confirm(el.getAttribute('data-confirm'))) { e.preventDefault(); }
    });
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (form.hasAttribute('data-confirm') && !confirm(form.getAttribute('data-confirm'))) { e.preventDefault(); }
    });
    // Stop double saves: after a form is sent, its submit buttons wait until the next page loads.
    // Runs after every other submit handler, and skips forms that were cancelled, GET searches and new-tab forms.
    document.addEventListener('submit', function (e) {
      var form = e.target;
      setTimeout(function () {
        if (e.defaultPrevented || (form.getAttribute('method') || 'get').toLowerCase() === 'get' || form.target === '_blank' || form.hasAttribute('data-no-busy')) return;
        form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (btn) {
          btn.disabled = true;
          btn.classList.add('tb-busy');
          // A form that downloads a file (PDF) does not leave the page: free the button again after a while.
          setTimeout(function () { btn.disabled = false; btn.classList.remove('tb-busy'); }, 8000);
        });
      }, 0);
    });
    // Coming back with the browser's Back button shows the page from cache: make the buttons usable again.
    window.addEventListener('pageshow', function () {
      document.querySelectorAll('.tb-busy').forEach(function (btn) { btn.disabled = false; btn.classList.remove('tb-busy'); });
    });
    // Sidebar drawer (below 1200px): close it when the backdrop or a menu link is tapped, using Soft UI's own toggle.
    document.addEventListener('click', function (e) {
      if (! document.body.classList.contains('g-sidenav-pinned')) return;
      if (e.target.closest('[data-sidenav-close]') || e.target.closest('#sidenav-main a.nav-link')) {
        var toggle = document.getElementById('iconNavbarSidenav');
        if (toggle) toggle.click();
      }
    });
    // Every table scrolls sideways inside its card on small screens instead of stretching the page.
    document.querySelectorAll('table.table').forEach(function (table) {
      if (table.closest('.table-responsive, .tb-table-wrap')) return;
      var wrap = document.createElement('div');
      wrap.className = 'tb-table-wrap';
      table.parentNode.insertBefore(wrap, table);
      wrap.appendChild(table);
    });
    if (navigator.platform.indexOf('Win') > -1 && document.querySelector('#sidenav-scrollbar')) {
      Scrollbar.init(document.querySelector('#sidenav-scrollbar'), { damping: '0.5' });
    }
  </script>
  <script>
    // Money columns in list tables line up on the right, like School Setting.
    document.querySelectorAll('table.tb-list').forEach(function (table) {
      table.querySelectorAll('thead th').forEach(function (th, i) {
        if (!/RM|Amount|Total|Pay|Deduction|Addition|Contribution|Salary/i.test(th.textContent) || /Month|Date|Name/i.test(th.textContent)) return;
        th.classList.add('text-end');
        table.querySelectorAll('tbody tr').forEach(function (tr) { if (tr.children[i]) tr.children[i].classList.add('text-end'); });
      });
    });
  </script>
  @yield('scripts')
  @stack('scripts')
</body>

</html>
