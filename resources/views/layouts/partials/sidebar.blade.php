@php
  /*
   * Sidebar menu. Each item: label, icon, route (or children), pattern (routeIs patterns
   * for the active state), admin (true = admins only, false = teachers only, null = everyone),
   * superadmin (true = superadmin only), heading (a section title instead of a link),
   * badge (optional count). Items whose route is not defined are skipped.
   */
  $user = auth()->user();
  $pendingLeave = ($user->isAdmin() && \Illuminate\Support\Facades\Schema::hasTable('leave_applications'))
      ? \App\Models\LeaveApplication::where('status', 'pending')->count()
      : 0;

  $menu = [
    ['label' => 'Dashboard', 'icon' => 'fa-house', 'route' => 'dashboard', 'pattern' => ['dashboard'], 'parent' => false],

    // Teacher menu
    ['heading' => 'Teaching', 'admin' => false],
    ['label' => 'My Classes', 'icon' => 'fa-chalkboard-user', 'route' => 'my_classes.index', 'pattern' => ['my_classes.*'], 'admin' => false],
    ['label' => 'Daycare Attendance', 'icon' => 'fa-clipboard-check', 'route' => 'daycare_attendance.index', 'pattern' => ['daycare_attendance.*'], 'admin' => false],
    ['label' => 'Student Comments', 'icon' => 'fa-comment-dots', 'route' => 'student_comment.index', 'pattern' => ['student_comment.*'], 'admin' => false],
    ['heading' => 'Timetable', 'admin' => false],
    ['label' => 'Daycare Timetable', 'icon' => 'fa-calendar-week', 'route' => 'timetable.view', 'pattern' => ['timetable.view'], 'admin' => false],
    ['label' => '1-to-1 Timetable', 'icon' => 'fa-calendar-days', 'route' => 'one_to_one_timetable', 'pattern' => ['one_to_one_timetable'], 'admin' => false],
    ['heading' => 'Me', 'admin' => false],
    ['label' => 'My Leave', 'icon' => 'fa-plane-departure', 'route' => 'my_leave.index', 'pattern' => ['my_leave.*'], 'admin' => false],
    ['label' => 'My Salary', 'icon' => 'fa-wallet', 'route' => 'my_salary.index', 'pattern' => ['my_salary.*'], 'admin' => false],

    // Parent menu
    ['label' => 'My children', 'icon' => 'fa-children', 'route' => 'parent.home', 'pattern' => ['parent.*'], 'parent' => true],

    // Admin menu, in four sections
    ['heading' => 'Students', 'admin' => true],
    ['label' => 'Students', 'icon' => 'fa-user-graduate', 'route' => 'student.index', 'pattern' => ['student.*'], 'admin' => true],
    ['label' => 'Daycare', 'icon' => 'fa-child-reaching', 'admin' => true, 'children' => [
      ['label' => 'Attendance', 'route' => 'daycare_attendance.index', 'pattern' => ['daycare_attendance.*']],
      ['label' => 'Timetable', 'route' => 'timetable.index', 'pattern' => ['timetable.*']],
      ['label' => 'Enrolments', 'route' => 'enrolment.index', 'pattern' => ['enrolment.*']],
    ]],
    ['label' => '1-to-1 Classes', 'icon' => 'fa-chalkboard-user', 'admin' => true, 'children' => [
      ['label' => 'Classes', 'route' => 'one_to_one.index', 'pattern' => ['one_to_one.*']],
      ['label' => 'Timetable', 'route' => 'one_to_one_timetable', 'pattern' => ['one_to_one_timetable']],
      ['label' => 'Attendance', 'route' => 'attendance.index', 'pattern' => ['attendance.*']],
      ['label' => 'Make-up Classes', 'route' => 'makeup.index', 'pattern' => ['makeup.*']],
      ['label' => 'Publish Timetable', 'route' => 'timetable_publish.index', 'pattern' => ['timetable_publish.*']],
    ]],
    ['label' => 'Lunch', 'icon' => 'fa-utensils', 'route' => 'lunch.index', 'pattern' => ['lunch.*'], 'admin' => true],
    ['label' => 'Transport', 'icon' => 'fa-van-shuttle', 'admin' => true, 'children' => [
      ['label' => 'Daily List', 'route' => 'transport.daily', 'pattern' => ['transport.daily']],
      ['label' => 'Assignments & Drivers', 'route' => 'transport.index', 'pattern' => ['transport.index', 'transport.create', 'transport.edit']],
    ]],

    ['heading' => 'Finance', 'admin' => true],
    ['label' => 'Reports', 'icon' => 'fa-chart-pie', 'route' => 'report.index', 'pattern' => ['report.*'], 'admin' => true],
    ['label' => 'Billing', 'icon' => 'fa-money-bill', 'admin' => true, 'children' => [
      ['label' => 'Monthly Account', 'route' => 'account_month.index', 'pattern' => ['account_month.*']],
      ['label' => 'Receipt', 'route' => 'receipt.index', 'pattern' => ['receipt.*']],
      ['label' => 'Fee Setting', 'route' => 'fee_setting.edit', 'pattern' => ['fee_setting.*']],
    ]],
    ['label' => 'Expenses', 'icon' => 'fa-receipt', 'admin' => true, 'children' => [
      ['label' => 'Payments', 'route' => 'payment.index', 'pattern' => ['payment.*']],
      ['label' => 'Food', 'route' => 'food.index', 'pattern' => ['food.*']],
      ['label' => 'Salary', 'route' => 'salary.index', 'pattern' => ['salary.*']],
    ]],
    ['label' => 'Bank Account', 'icon' => 'fa-building-columns', 'route' => 'bank_account.index', 'pattern' => ['bank_account.*'], 'admin' => true],
    ['label' => 'Branch Performance', 'icon' => 'fa-chart-column', 'route' => 'branch.performance', 'pattern' => ['branch.performance'], 'admin' => true, 'superadmin' => false],

    ['heading' => 'Staff', 'admin' => true],
    ['label' => 'Teachers', 'icon' => 'fa-users', 'route' => 'user.index', 'pattern' => ['user.index', 'user.create', 'user.edit'], 'admin' => true],
    ['label' => 'Leave Applications', 'icon' => 'fa-plane-departure', 'route' => 'leave.index', 'pattern' => ['leave.*'], 'admin' => true, 'badge' => $pendingLeave],

    ['heading' => 'Settings', 'admin' => true],
    ['label' => 'Branches', 'icon' => 'fa-code-branch', 'superadmin' => true, 'children' => [
      ['label' => 'All Branches', 'route' => 'branch.index', 'pattern' => ['branch.index', 'branch.create', 'branch.show', 'branch.edit']],
      ['label' => 'Transfer', 'route' => 'branch.transfer', 'pattern' => ['branch.transfer']],
      ['label' => 'Performance', 'route' => 'branch.performance', 'pattern' => ['branch.performance']],
    ]],
    ['label' => 'Master Setting', 'icon' => 'fa-gear', 'admin' => true, 'children' => [
      ['label' => 'School Setting', 'route' => 'school.index', 'pattern' => ['school.*']],
      ['label' => 'Bank Setting', 'route' => 'bank.index', 'pattern' => ['bank.*']],
    ]],
    ['label' => 'Activity Log', 'icon' => 'fa-clock-rotate-left', 'route' => 'activity_log.index', 'pattern' => ['activity_log.*'], 'superadmin' => true],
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
@endphp

<aside class="sidenav navbar navbar-vertical navbar-expand-xs border-0 border-radius-xl my-3 fixed-start ms-3" id="sidenav-main">
  <div class="sidenav-header">
    <i class="fas fa-times p-3 cursor-pointer text-secondary opacity-5 position-absolute end-0 top-0 d-none d-xl-none" aria-hidden="true" id="iconSidenav"></i>
    <a class="navbar-brand m-0 text-center d-block" href="{{ route('dashboard') }}">
      <img src="{{ asset('logo.png') }}" class="navbar-brand-img h-100 full_height" alt="Think Bright">
    </a>
  </div>
  <hr class="horizontal dark mt-0">
  <div class="collapse navbar-collapse w-auto h-auto" id="sidenav-collapse-main">
    <ul class="navbar-nav">
      @foreach ($menu as $i => $item)
        @continue(! $visible($item))

        @if (isset($item['heading']))
          <li class="nav-item mt-3">
            <h6 class="ps-4 ms-2 text-uppercase text-xs font-weight-bolder opacity-6 mb-1">{{ __($item['heading']) }}</h6>
          </li>
        @elseif (isset($item['children']))
          @php
            $children = array_values(array_filter($item['children'], fn ($c) => \Illuminate\Support\Facades\Route::has($c['route'])));
            $open = collect($children)->contains(fn ($c) => request()->routeIs(...$c['pattern']));
          @endphp
          @continue(empty($children))
          <li class="nav-item">
            <a class="nav-link {{ $open ? 'active' : '' }}" data-bs-toggle="collapse" href="#menu-{{ $i }}" role="button" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="menu-{{ $i }}">
              <div class="icon icon-shape icon-sm shadow border-radius-md bg-white text-center me-2 d-flex align-items-center justify-content-center">
                <i class="fa-solid {{ $item['icon'] }} text-dark"></i>
              </div>
              <span class="nav-link-text ms-1">{{ __($item['label']) }}</span>

            </a>
            <div class="collapse {{ $open ? 'show' : '' }}" id="menu-{{ $i }}">
              <ul class="nav ms-4 ps-3 tb-submenu">
                @foreach ($children as $child)
                  <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs(...$child['pattern']) ? 'active fw-bold' : '' }}" href="{{ route($child['route']) }}">
                      <span class="sidenav-normal">{{ __($child['label']) }}</span>
                    </a>
                  </li>
                @endforeach
              </ul>
            </div>
          </li>
        @else
          @continue(! \Illuminate\Support\Facades\Route::has($item['route']))
          @php $active = request()->routeIs(...$item['pattern']); @endphp
          <li class="nav-item">
            <a class="nav-link {{ $active ? 'active' : '' }}" href="{{ route($item['route']) }}">
              <div class="icon icon-shape icon-sm shadow border-radius-md bg-white text-center me-2 d-flex align-items-center justify-content-center">
                <i class="fa-solid {{ $item['icon'] }} text-dark"></i>
              </div>
              <span class="nav-link-text ms-1">{{ __($item['label']) }}</span>
              @if (! empty($item['badge']))
                <span class="badge bg-gradient-danger ms-auto">{{ $item['badge'] }}</span>
              @endif
            </a>
          </li>
        @endif
      @endforeach
    </ul>
  </div>
</aside>
