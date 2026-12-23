<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Shared look for the whole app: one icon per meaning, one colour per status,
 * and the page tabs that replace sidebar sub-menus. Presentation only: no data
 * is changed here, and every link still goes through the route's own middleware.
 */
class Ui
{
    /** One icon per thing, used in the sidebar, tiles, tabs and buttons. */
    public const ICONS = [
        // Services (same as the Students page tiles and switches)
        'daycare' => 'fa-house-chimney',
        'bath_lunch' => 'fa-utensils',
        'bath' => 'fa-shower',
        'tea_break' => 'fa-mug-hot',
        'transport' => 'fa-bus',
        'one_to_one' => 'fa-book-open',
        'secondary' => 'fa-people-group',
        'money' => 'fa-sack-dollar',
        // Pages
        'dashboard' => 'fa-house',
        'today' => 'fa-house',
        'attendance' => 'fa-clipboard-check',
        'lunch' => 'fa-bowl-food',
        'makeup' => 'fa-rotate',
        'leave' => 'fa-plane-departure',
        'students' => 'fa-user-graduate',
        'timetable' => 'fa-calendar-week',
        'staff' => 'fa-users',
        'payroll' => 'fa-money-check-dollar',
        'payslip' => 'fa-file-invoice-dollar',
        'fees' => 'fa-money-bill',
        'income' => 'fa-hand-holding-dollar',
        'expenses' => 'fa-receipt',
        'bank_account' => 'fa-building-columns',
        'reports' => 'fa-chart-pie',
        'performance' => 'fa-chart-column',
        'branches' => 'fa-code-branch',
        'transfer' => 'fa-right-left',
        'activity' => 'fa-clock-rotate-left',
        'fee_setting' => 'fa-sliders',
        'schools' => 'fa-school',
        'banks' => 'fa-landmark',
        'classes' => 'fa-chalkboard-user',
        'comments' => 'fa-comment-dots',
        'results' => 'fa-square-poll-vertical',
        'children' => 'fa-children',
        // Actions
        'add' => 'fa-plus',
        'view' => 'fa-eye',
        'edit' => 'fa-pencil-alt',
        'delete' => 'fa-trash-alt',
        'print' => 'fa-print',
        'pdf' => 'fa-file-pdf',
        'search' => 'fa-magnifying-glass',
        'back' => 'fa-arrow-left',
        'prev' => 'fa-chevron-left',
        'next' => 'fa-chevron-right',
    ];

    /** One colour per meaning. Keys are the status values already stored by the app. */
    public const TONES = [
        // Leave applications
        'pending' => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
        'cancelled' => 'neutral',
        // Make-up lessons
        'waiting' => 'warning',
        'scheduled' => 'info',
        'done' => 'success',
        'skipped' => 'neutral',
        // Bills and money
        'paid' => 'success',
        'unpaid' => 'warning',
        'overdue' => 'danger',
        // Attendance
        'present' => 'success',
        'absent' => 'danger',
        'on_leave' => 'info',
        'late' => 'warning',
        // General
        'active' => 'success',
        'inactive' => 'neutral',
        'on' => 'success',
        'off' => 'neutral',
    ];

    public static function icon(?string $key, string $fallback = 'fa-circle'): string
    {
        return self::ICONS[$key] ?? ($key && str_starts_with($key, 'fa-') ? $key : $fallback);
    }

    public static function tone(?string $status): string
    {
        $key = strtolower(str_replace([' ', '-'], '_', (string) $status));

        return in_array($key, ['success', 'warning', 'danger', 'info', 'neutral'], true) ? $key : (self::TONES[$key] ?? 'neutral');
    }

    /**
     * Page tabs. Pages that used to sit under one sidebar sub-menu share a tab row,
     * so every page stays one tap away. admin: true = admins only, false = teachers only.
     */
    public static function tabGroups(): array
    {
        return [
            'attendance' => [
                ['label' => 'Daycare today', 'route' => 'daycare_attendance.index', 'pattern' => ['daycare_attendance.index'], 'admin' => true],
                ['label' => 'Daycare', 'route' => 'daycare_attendance.index', 'pattern' => ['daycare_attendance.index'], 'admin' => false],
                // Opens the month of the day being viewed (?date=YYYY-MM-DD), like the old "Whole month" button.
                ['label' => 'Daycare month', 'route' => 'daycare_attendance.month', 'pattern' => ['daycare_attendance.month'], 'admin' => true,
                    'query' => fn () => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request('date')) ? ['month' => substr(request('date'), 0, 7)] : []],
                // 1-to-1 and secondary classes are marked on the same pages; ?type=secondary (or a secondary lesson) is the Secondary tab.
                ['label' => '1-to-1', 'route' => 'attendance.index', 'pattern' => ['attendance.*'], 'when' => fn () => ! self::secondaryAttendance()],
                ['label' => 'Secondary', 'route' => 'attendance.index', 'pattern' => ['attendance.*'], 'query' => fn () => ['type' => 'secondary'],
                    'when' => fn () => self::secondaryAttendance(), 'if' => fn () => \App\Models\SecondaryClass::ready()],
            ],
            // One "Timetable" (teacher menu): 1-to-1 and secondary are tabs.
            'timetable' => [
                ['label' => '1-to-1', 'route' => 'one_to_one_timetable', 'pattern' => ['one_to_one_timetable']],
                ['label' => 'Secondary', 'route' => 'secondary.timetable', 'pattern' => ['secondary.timetable'], 'if' => fn () => \App\Models\SecondaryClass::ready()],
            ],
            'transport' => [
                ['label' => 'Driver schedule', 'route' => 'transport.driver', 'pattern' => ['transport.driver']],
                ['label' => 'Assignments & drivers', 'route' => 'transport.index', 'pattern' => ['transport.index', 'transport.create', 'transport.edit']],
            ],
            'expenses' => [
                ['label' => 'This month', 'route' => 'payment.index', 'pattern' => ['payment.*']],
                ['label' => 'Monthly bills', 'route' => 'recurring_expense.index', 'pattern' => ['recurring_expense.*']],
            ],
        ];
    }

    /** True on the secondary part of the attendance pages. */
    public static function secondaryAttendance(): bool
    {
        return request()->query('type') === 'secondary' || request()->route('type') === 'secondary';
    }

    /** Tabs for the current page, already filtered for this user. Empty when the page has fewer than two. */
    public static function currentTabs($user): array
    {
        if (! $user || $user->isParent()) {
            return [];
        }
        foreach (self::tabGroups() as $tabs) {
            $tabs = array_values(array_filter($tabs, function ($tab) use ($user) {
                $admin = $tab['admin'] ?? null;
                if ($admin === true && ! $user->isAdmin()) return false;
                if ($admin === false && $user->isAdmin()) return false;
                if (isset($tab['if']) && ! ($tab['if'])()) return false;

                return Route::has($tab['route']);
            }));
            foreach ($tabs as $i => $tab) {
                $tabs[$i]['active'] = request()->routeIs(...$tab['pattern']) && (! isset($tab['when']) || ($tab['when'])());
                $tabs[$i]['url'] = route($tab['route'], isset($tab['query']) ? ($tab['query'])() : []);
            }
            if (count($tabs) > 1 && collect($tabs)->contains('active', true)) {
                return $tabs;
            }
        }

        return [];
    }
}
