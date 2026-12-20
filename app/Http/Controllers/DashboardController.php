<?php

namespace App\Http\Controllers;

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

        return $user->isAdmin()
            ? $this->admin()
            : $this->teacher($user);
    }

    private function admin()
    {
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

        $today = now()->startOfDay();
        $lunch = $this->lunchToday();
        $daycare = \App\Support\TodaySummary::daycare();
        $teachers = User::teachers()->where('is_active', 1)->pluck('id');
        $oneToOne = \App\Support\TodaySummary::oneToOne($classes);

        // [icon, label, how many today, link to the names]. Totals enrolled are on the Students page.
        $stats = [
            ['daycare', __('Daycare'), $daycare['expected']->count(), route('daycare_attendance.index')],
            ['fa-bowl-food', __('Lunch'), $lunch['sets'], route('lunch.index')],
            ['fa-mug-hot', __('Tea break'), \App\Support\LunchList::tea($today)['count'], route('lunch.index', ['tab' => 'tea'])],
            ['fa-shower', __('Bath'), \App\Support\LunchList::careFor($today)['bath']->count(), route('lunch.index', ['tab' => 'bath'])],
            ['fa-bus', __('Transport'), \App\Support\TransportList::active($today)->count(), route('transport.driver')],
            ['one_to_one', __('1-to-1 students'), $oneToOne['students'], route('one_to_one.index')],
            ['fa-chalkboard-user', __('1-to-1 teachers'), $oneToOne['teachers'], route('one_to_one.index')],
            ['fa-users', __('Teachers'), $teachers->diff($onLeaveToday->pluck('user_id'))->count(), route('user.index')],
        ];

        return view('dashboard.admin', [
            'stats' => $stats,
            'today' => \App\Support\TodaySummary::make(),
            'pendingLeave' => $pendingLeave,
            'onLeaveToday' => $onLeaveToday,
            'leaveLessons' => $leaveLessons,
            'waitingMakeups' => $waitingMakeups,
            'studentLeaves' => $studentLeaves,
            'sessions' => OneToOneClass::upcomingSessions($classes, 3),
            'lunch' => $lunch,
            'daycareToday' => $daycare,
        ]);
    }

    /** Who eats today: the saved lunch day, or (not saved yet) the usual list. */
    private function lunchToday(): array
    {
        $today = now()->startOfDay();
        if ($day = \App\Support\LunchList::forDate($today)) {
            $students = Student::allBranches()->whereIn('id', $day->student_ids ?? [])->orderBy('name')->get();
            $teachers = User::whereIn('id', $day->teacher_ids ?? [])->orderBy('name')->get(['id', 'name']);

            return ['saved' => true, 'students' => $students, 'teachers' => $teachers, 'extra' => (int) $day->extra_sets, 'sets' => $day->sets(), 'total' => (float) $day->total];
        }
        $s = now()->isWeekday() ? \App\Support\LunchList::suggested($today) : ['students' => collect(), 'teachers' => collect()];

        return ['saved' => false, 'students' => $s['students'], 'teachers' => $s['teachers'], 'extra' => 0, 'sets' => $s['students']->count() + $s['teachers']->count(), 'total' => null];
    }

    private function teacher(User $user)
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
        ]);
    }
}
