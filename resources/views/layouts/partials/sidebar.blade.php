@php
  /*
   * Sidebar menu. Each item: label, icon, route, pattern (routeIs patterns
   * for the active state), admin (true = admins only, false = teachers only, null = everyone),
   * superadmin (true = superadmin only, false = hidden from the superadmin), heading
   * (a section title instead of a link), badge (optional count). Items whose route is
   * not defined are skipped.
   */
  $user = auth()->user();
  $pendingLeave = ($user->isAdmin() && \Illuminate\Support\Facades\Schema::hasTable('leave_applications'))
      ? \App\Models\LeaveApplication::where('status', 'pending')->count()
      : 0;
  // Missed 1-to-1 lessons still waiting for a plan (read only; the Make-up page itself does the syncing).
  $waitingMakeup = ($user->isAdmin() && \Illuminate\Support\Facades\Schema::hasTable((new \App\Models\MakeupLesson)->getTable()))
      ? \App\Models\MakeupLesson::where('status', 'waiting')->count()
      : 0;
  $icon = fn ($key) => \App\Support\Ui::icon($key);

  /*
   * Flat sections, no folding sub-menus. Pages that used to be in a sub-menu are
   * reached through the tab row at the top of the page (see App\Support\Ui::tabGroups),
   * so every page stays reachable.
   */
  // The same page for teachers (Teaching) and admins (Students); hidden until its table exists.
  $results = fn (bool $admin) => \App\Models\StudentResult::ready() ? [['label' => 'Student results', 'icon' => $icon('results'), 'route' => 'student_result.index', 'pattern' => ['student_result.*'], 'admin' => $admin]] : [];
  $secondary = fn (bool $admin) => \App\Models\SecondaryClass::ready() ? array_merge($admin ? [['label' => 'Secondary classes', 'icon' => $icon('fa-people-group'), 'route' => 'secondary.index', 'pattern' => ['secondary.index', 'secondary.create', 'secondary.show', 'secondary.edit'], 'admin' => true]] : [],
      $admin ? [['label' => 'Secondary timetable', 'icon' => $icon('timetable'), 'route' => 'secondary.timetable', 'pattern' => ['secondary.timetable'], 'admin' => true]] : []) : [];
  $menu = [
    ['label' => 'Dashboard', 'icon' => $icon('dashboard'), 'route' => 'dashboard', 'pattern' => ['dashboard'], 'admin' => true],

    // Teacher menu
    ['label' => 'Dashboard', 'icon' => $icon('dashboard'), 'route' => 'dashboard', 'pattern' => ['dashboard'], 'admin' => false],
    // Attendance: one page, tabs Daycare / 1-to-1 / Secondary (a teacher sees only their own classes).
    ['heading' => 'Attendance', 'admin' => false],
    ['label' => 'Attendance', 'icon' => $icon('attendance'), 'route' => 'daycare_attendance.index', 'pattern' => ['daycare_attendance.*', 'attendance.*'], 'admin' => false],
    // Classes: what I teach (My classes) and when (Timetable, tabs 1-to-1 / Secondary).
    ['heading' => 'Classes', 'admin' => false],
    ['label' => 'My classes', 'icon' => $icon('classes'), 'route' => 'my_classes.index', 'pattern' => ['my_classes.*'], 'admin' => false],
    ['label' => 'Timetable', 'icon' => $icon('timetable'), 'route' => 'one_to_one_timetable', 'pattern' => ['one_to_one_timetable', 'secondary.timetable'], 'admin' => false],
    ['heading' => 'Students', 'admin' => false],
    ['label' => 'Student comments', 'icon' => $icon('comments'), 'route' => 'student_comment.index', 'pattern' => ['student_comment.*'], 'admin' => false],
    ...$results(false),
    ['heading' => 'Me', 'admin' => false],
    ['label' => 'My leave', 'icon' => $icon('leave'), 'route' => 'my_leave.index', 'pattern' => ['my_leave.*'], 'admin' => false],
    ['label' => 'My payslips', 'icon' => $icon('payslip'), 'route' => 'my_salary.index', 'pattern' => ['my_salary.*'], 'admin' => false],

    // Parent menu
    ['label' => 'My children', 'icon' => $icon('children'), 'route' => 'parent.home', 'pattern' => ['parent.*'], 'parent' => true],

    // Admin menu: what is used every day first, what is set up once last (Master settings, superadmin only; an admin has Schools under Students).
    ['heading' => 'Daily', 'admin' => true],
    ['label' => 'Attendance', 'icon' => $icon('attendance'), 'route' => 'daycare_attendance.index', 'pattern' => ['daycare_attendance.*', 'attendance.*'], 'admin' => true],
    ['label' => 'Bath, lunch & tea break', 'icon' => $icon('lunch'), 'route' => 'lunch.week', 'pattern' => ['lunch.*'], 'admin' => true],
    ['label' => 'Transport', 'icon' => $icon('transport'), 'route' => 'transport.driver', 'pattern' => ['transport.*'], 'admin' => true],
    ['label' => 'Make-up classes', 'icon' => $icon('makeup'), 'route' => 'makeup.index', 'pattern' => ['makeup.*'], 'admin' => true, 'badge' => $waitingMakeup],

    ['heading' => 'Students', 'admin' => true],
    ['label' => 'Students', 'icon' => $icon('students'), 'route' => 'student.index', 'pattern' => ['student.*'], 'admin' => true],
    ['label' => '1-to-1 classes', 'icon' => $icon('one_to_one'), 'route' => 'one_to_one.index', 'pattern' => ['one_to_one.*'], 'admin' => true],
    ['label' => '1-to-1 timetable', 'icon' => $icon('timetable'), 'route' => 'one_to_one_timetable', 'pattern' => ['one_to_one_timetable'], 'admin' => true],
    ...$secondary(true),
    ...$results(true),
    ['label' => 'Schools', 'icon' => $icon('schools'), 'route' => 'school.index', 'pattern' => ['school.*'], 'admin' => true, 'superadmin' => false],

    ['heading' => 'Accounts', 'admin' => true],
    ['label' => 'Monthly fees', 'icon' => $icon('fees'), 'route' => 'account_month.index', 'pattern' => ['account_month.*', 'receipt.*'], 'admin' => true],
    ['label' => 'Other income', 'icon' => $icon('income'), 'route' => 'extra_received.index', 'pattern' => ['extra_received.*'], 'admin' => true],
    ['label' => 'Expenses', 'icon' => $icon('expenses'), 'route' => 'payment.index', 'pattern' => ['payment.*', 'recurring_expense.*'], 'admin' => true],
    ['label' => 'Bank accounts', 'icon' => $icon('bank_account'), 'route' => 'bank_account.index', 'pattern' => ['bank_account.*'], 'admin' => true],

    ['heading' => 'Teachers', 'admin' => true],
    ['label' => 'Teachers', 'icon' => $icon('staff'), 'route' => 'user.index', 'pattern' => ['user.index', 'user.create', 'user.show', 'user.edit'], 'admin' => true],
    ['label' => 'Payroll', 'icon' => $icon('payroll'), 'route' => 'salary.index', 'pattern' => ['salary.*'], 'admin' => true],
    ['label' => 'Leave applications', 'icon' => $icon('leave'), 'route' => 'leave.index', 'pattern' => ['leave.*'], 'admin' => true, 'badge' => $pendingLeave],

    ['heading' => 'Reports', 'superadmin' => true],
    ['label' => 'Reports', 'icon' => $icon('reports'), 'route' => 'report.index', 'pattern' => ['report.*'], 'superadmin' => true],
    ['label' => 'Branch performance', 'icon' => $icon('performance'), 'route' => 'branch.performance', 'pattern' => ['branch.performance'], 'superadmin' => true],
    ['label' => 'Activity log', 'icon' => $icon('activity'), 'route' => 'activity_log.index', 'pattern' => ['activity_log.*'], 'superadmin' => true],

    ['heading' => 'Master settings', 'superadmin' => true],
    ['label' => 'Branches', 'icon' => $icon('branches'), 'route' => 'branch.index', 'pattern' => ['branch.index', 'branch.create', 'branch.show', 'branch.edit'], 'superadmin' => true],
    ['label' => 'Admins', 'icon' => 'fa-user-shield', 'route' => 'admin_account.index', 'pattern' => ['admin_account.*'], 'superadmin' => true],
    ['label' => 'Transfers', 'icon' => $icon('transfer'), 'route' => 'branch.transfer', 'pattern' => ['branch.transfer'], 'superadmin' => true],
    ['label' => 'Schools', 'icon' => $icon('schools'), 'route' => 'school.index', 'pattern' => ['school.*'], 'superadmin' => true],
    ['label' => 'Banks', 'icon' => $icon('banks'), 'route' => 'bank.index', 'pattern' => ['bank.*'], 'superadmin' => true],
  ];

  $visible = function ($item) use ($user) {
      $admin = $item['admin'] ?? null;
      $super = $item['superadmin'] ?? null;
      // Parents only see parent items; staff never see them.
      if (($item['parent'] ?? false) !== $user->isParent()) return false;
      if ($super === true && ! $user->isSuperadmin()) return false;
      if ($super === false && $user->isSuperadmin()) return false;
      if ($admin === true && ! $user->isAdmin()) return false;
      if ($admin === false && $user->isAdmin()) return false;
      return true;
  };

  // Top-bar breadcrumb: section heading / menu item / tab (shared with the top bar, which is drawn after this).
  $crumbHeading = null; $crumbItem = null;
  foreach ($menu as $item) {
      if (! $visible($item)) continue;
      if (isset($item['heading'])) { $heading = $item['heading']; continue; }
      if (! \Illuminate\Support\Facades\Route::has($item['route'])) continue;
      if (request()->routeIs(...$item['pattern'])) { $crumbHeading = $heading ?? null; $crumbItem = $item; break; }
  }
  $crumbTab = collect(\App\Support\Ui::currentTabs($user))->firstWhere('active', true);
  \Illuminate\Support\Facades\View::share('tbCrumbs', $crumbItem ? [
      'heading' => $crumbHeading,
      'label' => $crumbItem['label'],
      'url' => route($crumbItem['route']),
      'tab' => $crumbTab['label'] ?? null,
  ] : null);
@endphp

<aside class="sidenav navbar navbar-vertical navbar-expand-xs fixed-start tb-sidebar" id="sidenav-main">
  <div class="sidenav-header tb-side-brand">
    <i class="fas fa-times p-3 cursor-pointer text-secondary opacity-5 position-absolute end-0 top-0 d-none d-xl-none" aria-hidden="true" id="iconSidenav"></i>
    <a class="navbar-brand m-0 d-flex align-items-center" href="{{ route('dashboard') }}">
      <img src="{{ asset('tms-icon.png') }}" alt="" class="tb-side-logo">
      <span class="tb-side-name">{{ __('Tuition Management System') }}</span>
    </a>
  </div>
  <div class="collapse navbar-collapse w-auto h-auto" id="sidenav-collapse-main">
    <ul class="navbar-nav">
      @foreach ($menu as $i => $item)
        @continue(! $visible($item))

        @if (isset($item['heading']))
          <li class="nav-item">
            <h6 class="tb-nav-heading">{{ __($item['heading']) }}</h6>
          </li>
        @else
          @continue(! \Illuminate\Support\Facades\Route::has($item['route']))
          @php $active = request()->routeIs(...$item['pattern']); @endphp
          <li class="nav-item">
            <a class="nav-link {{ $active ? 'active' : '' }}" href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif>
              <i class="fa-solid {{ $item['icon'] }} tb-nav-icon" aria-hidden="true"></i>
              <span class="nav-link-text">{{ __($item['label']) }}</span>
              @if (! empty($item['badge']))
                <span class="tb-nav-badge" title="{{ __('Waiting') }}">{{ $item['badge'] }}</span>
              @endif
            </a>
          </li>
        @endif
      @endforeach
    </ul>
  </div>
  {{-- Who is signed in (the menu at the top right has Profile and Log Out). --}}
  <div class="tb-side-user">
    <span class="tb-user-icon" aria-hidden="true"><i class="fa-regular fa-user"></i></span>
    <span class="tb-side-user-text">
      <span class="tb-side-user-name">{{ $user->name }}</span>
      <span class="tb-side-user-role">{{ __(ucfirst($user->role ?? 'user')) }}</span>
    </span>
  </div>
</aside>
