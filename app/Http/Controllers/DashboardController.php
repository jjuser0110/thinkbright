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
        // Secondary (group) classes running now: today's numbers, upcoming list, leave and attendance checks.
        $secClasses = \App\Models\SecondaryClass::ready() ? \App\Models\SecondaryClass::with('teacher')->running()->get() : collect();
        $pendingLeave = LeaveApplication::with('user')->where('status', 'pending')->oldest()->take(5)->get()
            ->each(fn ($l) => $l->booked = $l->bookedMakeups())   // make-ups and covers they were going to teach
            ->each(fn ($l) => $l->lessonCount = count($l->oneToOneLessons()) + $l->booked->whereInstanceOf(\App\Models\MakeupLesson::class)->count())
            ->each(fn ($l) => $l->secondaryCount = $l->booked->whereInstanceOf(\App\Models\SecondaryMakeup::class)->count() + \App\Support\ClassSessions::between($secClasses->where('teacher_id', $l->user_id), $l->start_date, $l->end_date)
                ->filter(fn ($s) => $l->coversLesson($s['date'], $s['class']->start_time, $s['class']->end_time))->count());
        \App\Models\MakeupLesson::sync();
        \App\Models\SecondaryMakeup::sync();
        $waitingMakeups = \App\Models\MakeupLesson::where('status', 'waiting')->count();
        $waitingSecondary = \App\Models\SecondaryMakeup::ready() ? \App\Models\SecondaryMakeup::where('status', 'waiting')->count() : 0;
        // Make-ups still to arrange (1-to-1 and secondary): today's first (e.g. a teacher on leave today), then the oldest; 5 shown.
        $row = fn ($date, $class, $who, $reason, $url) => ['date' => $date, 'class' => $class, 'who' => $who, 'reason' => $reason, 'url' => $url, 'today' => $date->isToday()];
        $toArrange = \App\Models\MakeupLesson::with(['oneToOneClass', 'student'])->where('status', 'waiting')->orderBy('missed_date')->take(20)->get()
            ->filter(fn ($m) => $m->oneToOneClass)
            ->map(fn ($m) => $row($m->missed_date, $m->oneToOneClass, $m->student?->name.' · '.$m->oneToOneClass->subject, $m->reason, route('makeup.edit', $m)))
            ->concat(\App\Models\SecondaryMakeup::ready() ? \App\Models\SecondaryMakeup::with(['secondaryClass', 'student'])->where('status', 'waiting')->orderBy('missed_date')->take(20)->get()
                ->filter(fn ($m) => $m->secondaryClass)
                ->map(fn ($m) => $row($m->missed_date, $m->secondaryClass, ($m->isWholeClass() ? __('Whole class') : $m->student?->name).' · '.$m->secondaryClass->subject.' '.$m->secondaryClass->levelName(),
                    $m->reason, route('makeup.secondary.edit', $m->id))) : [])
            ->sortBy(fn ($r) => [$r['today'] ? 0 : 1, $r['date']->format('Y-m-d'), $r['class']->start_time])->take(5)->values();
        // Lessons of the past 7 days (1-to-1 and secondary) that nobody has marked: cover lessons and make-up days
        // count (for the teacher who teaches them); lessons moved or cancelled, and days the teacher was on leave, do not.
        [$from, $to] = [now()->subDays(7)->startOfDay(), now()->subDay()->startOfDay()];
        $past = \App\Models\SecondaryMakeup::adjust(\App\Support\ClassSessions::between($classes->concat($secClasses), $from, $to), null, $from, $to);
        $covers1 = \App\Models\MakeupLesson::where('plan', 'cover')->whereNotNull('teacher_id')->whereBetween('missed_date', [$from->toDateString(), $to->toDateString()])->get()
            ->keyBy(fn ($m) => $m->one_to_one_class_id.':'.$m->missed_date->toDateString());
        $teacherOf = fn ($s) => isset($s['makeup']) && $s['makeup']->teacher_id ? (int) $s['makeup']->teacher_id
            : ($s['class'] instanceof OneToOneClass && ($c = $covers1->get($s['class']->id.':'.$s['date']->toDateString())) ? (int) $c->teacher_id : $s['class']->teacher_id);
        $leaves = LeaveApplication::where('status', 'approved')->whereDate('end_date', '>=', now()->subDays(7))->whereDate('start_date', '<', now()->toDateString())->get();
        $past = $past->reject(fn ($s) => $leaves->contains(fn ($l) => $l->user_id === $teacherOf($s) && $l->coversLesson($s['date'], $s['class']->start_time, $s['class']->end_time)))->values();
        // A cover lesson the cover teacher marked is done.
        $past = $past->reject(fn ($s) => $s['class'] instanceof OneToOneClass && $covers1->get($s['class']->id.':'.$s['date']->toDateString())?->attendance)->values();
        $marks = \App\Support\ClassSessions::marks($past);
        $notMarked = $past->filter(fn ($s) => $marks->get(\App\Support\ClassSessions::key(get_class($s['class']), $s['class']->id, $s['date']), collect())->isEmpty())->count()
            // 1-to-1 make-ups on another day: marked on the make-up itself.
            + \App\Models\MakeupLesson::where('plan', 'makeup')->where('status', 'scheduled')->whereNull('attendance')
                ->whereBetween('makeup_date', [$from->toDateString(), $to->toDateString()])->count();

        $today = now()->startOfDay();
        $lunch = $this->lunchToday();
        $daycare = \App\Support\TodaySummary::daycare();
        $oneToOne = \App\Support\TodaySummary::oneToOne($classes);
        $secToday = $secClasses->filter(fn ($c) => \App\Support\ClassSessions::meetsOn($c, $today))->values();

        // [icon, label, how many today, link to the names]. Totals enrolled are on the Students page.
        $stats = [
            ['daycare', __('Daycare'), $daycare['expected']->count(), route('daycare_attendance.index'), null],
            ['fa-bowl-food', __('Lunch'), $lunch['sets'], route('lunch.index'), null],
            ['fa-mug-hot', __('Tea break'), \App\Support\LunchList::tea($today)['count'], route('lunch.index', ['tab' => 'tea']), null],
            ['fa-shower', __('Bath'), \App\Support\LunchList::careFor($today)['bath']->count(), route('lunch.index', ['tab' => 'bath']), null],
            ['fa-bus', __('Transport'), \App\Support\TransportList::active($today)->count(), route('transport.driver'), null],
            ['one_to_one', __('1-to-1 students'), $oneToOne['students'], route('one_to_one.index'), null],
            ...(\App\Models\SecondaryClass::ready() ? [['secondary', __('Secondary students'), $secToday->flatMap(fn ($c) => $c->studentsOn($today)->pluck('id'))->unique()->count(), route('secondary.timetable'), null]] : []),
        ];

        return view('dashboard.admin', [
            'stats' => $stats,
            'today' => \App\Support\TodaySummary::make(),
            'pendingLeave' => $pendingLeave,
            'notMarked' => $notMarked,
            'pickupsAway' => \App\Support\TransportList::active($today)->whereNotNull('person_warning')->count(),
            'handOver' => \App\Support\TeacherStatus::classesToHandOver(),
            'waitingMakeups' => $waitingMakeups,
            'waitingSecondary' => $waitingSecondary,
            'toArrange' => $toArrange,
            'sessions' => \App\Models\SecondaryMakeup::adjust(OneToOneClass::upcomingSessions($classes->concat($secClasses), 3), null, now()->startOfDay(), now()->addDays(2)->startOfDay()),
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
            // Coming up: 1-to-1 and secondary lessons, by date and time.
            // Secondary: a lesson moved / covered by someone else is left out; make-up and cover lessons I teach are added.
            'sessions' => \App\Models\SecondaryMakeup::adjust(OneToOneClass::upcomingSessions($classes->concat(\App\Models\SecondaryClass::ready() ? \App\Models\SecondaryClass::running()->where('teacher_id', $user->id)->get() : []), 7),
                $user->id, now()->startOfDay(), now()->addDays(6)->startOfDay()),
            'balances' => MyLeaveController::balances($user),
            'recent' => \App\Support\ClassSessions::recentFor($user->id),
            'recentMakeups' => \App\Models\MakeupLesson::recentForTeacher($user->id),
            'commission' => $user->oneToOneCommission(now()->year, now()->month),
            'classCount' => $user->oneToOneClasses()->currentlyActive()->count(),
            'secondaryCount' => \App\Models\SecondaryClass::ready() ? \App\Models\SecondaryClass::running()->where('teacher_id', $user->id)->count() : null,
            'pendingLeave' => $user->leaveApplications()->where('status', 'pending')->count(),
            'makeups' => \App\Models\MakeupLesson::forTeacher($user->id),
        ]);
    }
}
