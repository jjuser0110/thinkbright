<?php

namespace App\Http\Controllers;

use App\Models\DaycareTimetable;
use App\Models\LeaveApplication;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        \App\Support\LunchList::autoFill();   // usual lunch for school days not saved yet (admins)
        $todayTimetable = now()->isWeekday()
            ? DaycareTimetable::with(['teacher', 'branch'])->where('day', now()->dayOfWeekIso)->orderBy('start_time')->get()
            : collect();

        return $user->isAdmin()
            ? $this->admin($todayTimetable)
            : $this->teacher($user, $todayTimetable);
    }

    private function admin($todayTimetable)
    {
        $active = Student::active();

        $stats = [
            ['fa-user-graduate', __('Active students'), (clone $active)->count(), route('student.index')],
            ['fa-child-reaching', __('Daycare'), (clone $active)->where('daycare', true)->count(), route('student.index', ['service' => 'daycare'])],
            ['fa-utensils', __('Bath & lunch'), (clone $active)->where('bath_lunch', true)->count(), route('lunch.index')],
            ['fa-van-shuttle', __('Transport'), (clone $active)->where('transport', true)->count(), route('transport.driver')],
            ['fa-chalkboard-user', __('1-to-1 classes'), OneToOneClass::currentlyActive()->count(), route('one_to_one.index')],
            ['fa-users', __('Teachers'), User::teachers()->where('is_active', 1)->count(), route('user.index')],
        ];

        $classes = OneToOneClass::with(['student', 'teacher'])->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', now()))
            ->get();

        // Leave in one place: pending ones (with the lessons they would affect) to approve here,
        // and today's lessons of teachers on leave with their make-up / cover teacher.
        $pendingLeave = LeaveApplication::with('user')->where('status', 'pending')->oldest()->take(5)->get()
            ->each(fn ($l) => $l->lessonCount = count(\App\Models\MakeupLesson::lessonsDuring($l->user_id, $l->start_date, $l->end_date)));
        \App\Models\MakeupLesson::sync();
        $onLeaveToday = LeaveApplication::with('user')->where('status', 'approved')
            ->whereDate('start_date', '<=', now())->whereDate('end_date', '>=', now())->get();
        $makeups = \App\Models\MakeupLesson::with('teacher')->where('reason', 'teacher_leave')
            ->whereDate('missed_date', now()->toDateString())->get()->keyBy('one_to_one_class_id');
        $leaveLessons = $onLeaveToday->mapWithKeys(fn ($l) => [$l->user_id => collect(\App\Models\MakeupLesson::lessonsDuring($l->user_id, now(), now()))
            ->map(fn ($s) => ['class' => $s['class'], 'makeup' => $makeups[$s['class']->id] ?? null])]);
        $waitingMakeups = \App\Models\MakeupLesson::where('status', 'waiting')->count();
        $studentLeaves = \App\Models\StudentLeave::with('student')->whereDate('end_date', '>=', now()->toDateString())
            ->whereDate('start_date', '<=', now()->addDays(7)->toDateString())->orderBy('start_date')->get();

        return view('dashboard.admin', [
            'stats' => $stats,
            'today' => \App\Support\TodaySummary::make(),
            'pickups' => \App\Support\TransportList::active(now()->startOfDay()),
            'pendingLeave' => $pendingLeave,
            'onLeaveToday' => $onLeaveToday,
            'leaveLessons' => $leaveLessons,
            'waitingMakeups' => $waitingMakeups,
            'studentLeaves' => $studentLeaves,
            'sessions' => OneToOneClass::upcomingSessions($classes, 3),
            'todayTimetable' => $todayTimetable,
            'lunch' => $this->lunchToday(),
        ]);
    }

    /** Who eats today: the saved lunch day, or (not saved yet) the usual list. */
    private function lunchToday(): array
    {
        $today = now()->startOfDay();
        if ($day = \App\Support\LunchList::forDate($today)) {
            $students = Student::allBranches()->whereIn('id', $day->student_ids ?? [])->orderBy('name')->get(['id', 'name', 'bath_lunch']);
            $teachers = User::whereIn('id', $day->teacher_ids ?? [])->orderBy('name')->get(['id', 'name']);

            return ['saved' => true, 'students' => $students, 'teachers' => $teachers, 'extra' => (int) $day->extra_sets, 'sets' => $day->sets(), 'total' => (float) $day->total];
        }
        $s = now()->isWeekday() ? \App\Support\LunchList::suggested($today) : ['students' => collect(), 'teachers' => collect()];

        return ['saved' => false, 'students' => $s['students'], 'teachers' => $s['teachers'], 'extra' => 0, 'sets' => $s['students']->count() + $s['teachers']->count(), 'total' => null];
    }

    private function teacher(User $user, $todayTimetable)
    {
        $classes = $user->oneToOneClasses()->with('student')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', now()))
            ->get();

        return view('dashboard.teacher', [
            'sessions' => OneToOneClass::upcomingSessions($classes, 7),
            'balances' => MyLeaveController::balances($user),
            'recent' => \App\Support\ClassSessions::recentFor($user->id),
            'recentMakeups' => \App\Models\MakeupLesson::recentForTeacher($user->id),
            'commission' => $user->oneToOneCommission(now()->year, now()->month),
            'classCount' => $user->oneToOneClasses()->currentlyActive()->count(),
            'pendingLeave' => $user->leaveApplications()->where('status', 'pending')->count(),
            'makeups' => \App\Models\MakeupLesson::forTeacher($user->id),
            'todayTimetable' => $todayTimetable,
        ]);
    }
}
