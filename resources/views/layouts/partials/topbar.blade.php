@php
  $user = auth()->user();
  $unread = $user->unreadNotifications()->latest()->take(5)->get();
  $unreadCount = $user->unreadNotifications()->count();
  $locales = \App\Http\Middleware\SetLocale::LOCALES;
  $currentBranch = \App\Support\BranchContext::current();
@endphp

<nav class="navbar navbar-main navbar-expand-lg px-0 shadow-none tb-topbar" id="navbarBlur" navbar-scroll="true">
  <div class="container-fluid py-1 px-3">
    {{-- Left: the menu button on tablets and phones, then a short breadcrumb (the page header below shows the full title). --}}
    <div class="d-flex align-items-center gap-3 min-w-0">
      <a href="javascript:;" class="nav-link text-body p-0 d-xl-none tb-hamburger" id="iconNavbarSidenav" aria-label="{{ __('Menu') }}">
        <div class="sidenav-toggler-inner">
          <i class="sidenav-toggler-line"></i>
          <i class="sidenav-toggler-line"></i>
          <i class="sidenav-toggler-line"></i>
        </div>
      </a>
      <nav class="tb-topcrumb d-flex" aria-label="{{ __('Breadcrumb') }}">
        <a href="{{ route('dashboard') }}" class="tb-topcrumb-root">{{ __('Tuition Management System') }}</a>
        @php
          // Root / sidebar section / menu item / tab or sub page. The last part is plain text.
          $c = $tbCrumbs ?? null;
          $pageTitle = trim($__env->yieldContent('title'));
          $parts = [];
          if ($c) {
              if ($c['heading']) $parts[] = [__($c['heading']), null];
              $parts[] = [__($c['label']), $c['url']];
              $title = html_entity_decode($pageTitle);
              // A title that only repeats the menu item (e.g. "Lunch · Week") adds nothing.
              $repeats = stripos($title, __($c['label'])) === 0;
              $own = html_entity_decode(trim($__env->yieldContent('crumb')));   // a page may name its own last part
              $last = $own !== '' ? $own : ($c['tab'] ? __($c['tab']) : ($repeats ? null : $title));
              if ($last && strcasecmp($last, __($c['label'])) !== 0) $parts[] = [$last, null];
          } elseif ($pageTitle !== '') {
              $parts[] = [html_entity_decode($pageTitle), null];
          }
        @endphp
        @foreach ($parts as $i => [$text, $url])
          <span class="tb-topcrumb-sep tb-topcrumb-root">/</span>
          @if ($loop->last)
            <span class="tb-topcrumb-current" aria-current="page">{{ $text }}</span>
          @elseif ($url)
            <a href="{{ $url }}" class="tb-topcrumb-root">{{ $text }}</a>
          @else
            <span class="tb-topcrumb-root">{{ $text }}</span>
          @endif
        @endforeach
      </nav>
    </div>

    <ul class="navbar-nav ms-auto flex-row align-items-center gap-3">

      {{-- Branch: the superadmin switches between all branches, an admin between their own; everyone else just sees theirs --}}
      @php $switchable = \App\Support\BranchContext::switchable(); @endphp
      @if ($user->isSuperadmin() || $switchable->isNotEmpty())
        <li class="nav-item dropdown d-flex align-items-center">
          <a href="javascript:;" class="nav-link tb-top-select" id="branchDropdown" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Branch') }}">
            <i class="fa-solid fa-code-branch"></i>
            <span class="tb-top-select-text">{{ $currentBranch?->name ?? __('All branches') }}</span>
            <i class="fa-solid fa-chevron-down tb-top-caret"></i>
          </a>
          <ul class="dropdown-menu dropdown-menu-end px-2 py-2" aria-labelledby="branchDropdown">
            <li class="px-2 pb-1 text-xs text-secondary">{{ __('Show data for') }}</li>
            @foreach (($user->isSuperadmin() ? [null => __('All branches')] : []) + $switchable->pluck('name', 'id')->all() as $id => $name)
              <li>
                <form method="POST" action="{{ route('branch.switch') }}">
                  @csrf
                  <input type="hidden" name="branch_id" value="{{ $id }}">
                  <button type="submit" class="dropdown-item border-radius-md {{ ($currentBranch?->id) == $id ? 'active' : '' }}">{{ $name }}</button>
                </form>
              </li>
            @endforeach
          </ul>
        </li>
      @elseif ($currentBranch)
        <li class="nav-item d-flex align-items-center">
          <span class="tb-top-select" title="{{ __('Branch') }}"><i class="fa-solid fa-code-branch"></i><span class="tb-top-select-text">{{ $currentBranch->name }}</span></span>
        </li>
      @endif

      {{-- Notifications --}}
      <li class="nav-item dropdown d-flex align-items-center">
        <a href="javascript:;" class="nav-link text-body p-0 position-relative" id="notifDropdown" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Notifications') }}">
          <i class="fa-regular fa-bell fa-lg"></i>
          @if ($unreadCount)
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger tb-badge">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>
          @endif
        </a>
        <ul class="dropdown-menu dropdown-menu-end px-2 py-2 me-sm-n2 tb-notif-menu" aria-labelledby="notifDropdown">
          <li class="d-flex justify-content-between align-items-center px-2 pb-2">
            <span class="text-sm font-weight-bold">{{ __('Notifications') }}</span>
            @if ($unreadCount)
              <form method="POST" action="{{ route('notifications.read_all') }}">
                @csrf
                <button type="submit" class="btn btn-link btn-sm p-0 m-0 text-xs">{{ __('Mark all read') }}</button>
              </form>
            @endif
          </li>
          @forelse ($unread as $n)
            <li>
              <a class="dropdown-item border-radius-md py-2" href="{{ route('notifications.open', $n->id) }}">
                <div class="d-flex flex-column">
                  <span class="text-sm">{{ \App\Support\NotificationText::render($n->data) }}</span>
                  <span class="text-xs text-secondary"><i class="fa-regular fa-clock me-1"></i>{{ $n->created_at->diffForHumans() }}</span>
                </div>
              </a>
            </li>
          @empty
            <li class="px-2 py-2 text-sm text-secondary">{{ __('No new notifications') }}</li>
          @endforelse
          <li><hr class="dropdown-divider my-1"></li>
          <li><a class="dropdown-item border-radius-md text-center text-sm" href="{{ route('notifications.index') }}">{{ __('View all') }}</a></li>
        </ul>
      </li>

      {{-- Language --}}
      <li class="nav-item dropdown d-flex align-items-center">
        <a href="javascript:;" class="nav-link text-body p-0" id="langDropdown" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Language') }}">
          <i class="fa-solid fa-globe fa-lg"></i>
          <span class="d-none d-md-inline text-sm ms-1">{{ $locales[app()->getLocale()] ?? 'English' }}</span>
        </a>
        <ul class="dropdown-menu dropdown-menu-end px-2 py-2" aria-labelledby="langDropdown">
          @foreach ($locales as $code => $label)
            <li>
              <a class="dropdown-item border-radius-md {{ app()->getLocale() === $code ? 'active' : '' }}" href="{{ route('locale.switch', $code) }}">{{ $label }}</a>
            </li>
          @endforeach
        </ul>
      </li>

      {{-- Light / dark --}}
      <li class="nav-item d-flex align-items-center">
        <button type="button" class="btn btn-link nav-link text-body p-0 m-0" data-theme-toggle aria-label="{{ __('Toggle light/dark mode') }}">
          <i class="fa-solid fa-moon fa-lg tb-icon-dark"></i>
          <i class="fa-solid fa-sun fa-lg tb-icon-light"></i>
        </button>
      </li>

      {{-- User --}}
      <li class="nav-item dropdown d-flex align-items-center">
        <a href="javascript:;" class="nav-link text-body p-0 d-flex align-items-center" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false">
          <span class="tb-user-icon me-2" aria-hidden="true"><i class="fa-regular fa-user"></i></span>
          <span class="d-none d-md-inline text-sm font-weight-bold">{{ $user->name }}</span>
          <i class="fa-solid fa-chevron-down tb-top-caret ms-1 d-none d-md-inline"></i>
        </a>
        <ul class="dropdown-menu dropdown-menu-end px-2 py-2" aria-labelledby="userDropdown">
          <li class="px-2 pb-2 text-xs text-secondary">{{ $user->username }} · {{ __(ucfirst($user->role ?? 'user')) }}</li>
          @unless ($user->isParent())
            <li><a class="dropdown-item border-radius-md" href="{{ route('profile.edit') }}"><i class="fa-solid fa-user me-2"></i>{{ __('Profile') }}</a></li>
          @endunless
          <li><a class="dropdown-item border-radius-md" href="{{ route('user.change_password') }}"><i class="fa-solid fa-lock me-2"></i>{{ __('Change Password') }}</a></li>
          <li><hr class="dropdown-divider my-1"></li>
          <li>
            <form method="POST" action="{{ route('logout') }}">
              @csrf
              <button type="submit" class="dropdown-item border-radius-md text-danger"><i class="fa-solid fa-right-from-bracket me-2"></i>{{ __('Log Out') }}</button>
            </form>
          </li>
        </ul>
      </li>
    </ul>
  </div>
</nav>
