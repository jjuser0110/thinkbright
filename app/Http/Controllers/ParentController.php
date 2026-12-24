<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ClassAttendance;
use App\Models\DaycareAttendance;
use App\Models\MakeupLesson;
use App\Models\Student;
use App\Models\StudentLeave;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What a parent sees: each child's timetable, attendance, bills, and leave. */
class ParentController extends Controller
{
    public function home(Request $request)
    {
        $parent = $request->user();
        abort_unless($parent->isParent(), 403);

        $children = $parent->children()->get();
        $child = $children->firstWhere('id', $request->integer('child')) ?? $children->first();
        if (! $child) {
            return view('parent.home', ['children' => $children, 'child' => null]);
        }

        $since = now()->subMonths(2)->startOfDay();
        $attendance = ClassAttendance::allBranches()->with('attendable.teacher')->where('student_id', $child->id)
            ->whereDate('date', '>=', $since)->whereDate('date', '<=', now()->toDateString())->get()
            ->map(fn ($a) => ['date' => $a->date, 'what' => $a->attendable?->subject ?? __('Class'), 'status' => $a->status,
                'label' => __(ClassAttendance::STATUSES[$a->status] ?? $a->status), 'color' => ClassAttendance::COLORS[$a->status] ?? 'secondary']);
        if ($child->daycare) {
            $attendance = $attendance->concat(DaycareAttendance::allBranches()->where('student_id', $child->id)->whereDate('date', '>=', $since)->whereDate('date', '<=', now()->toDateString())->get()
                ->map(fn ($a) => ['date' => $a->date, 'what' => __('Daycare'), 'status' => $a->status,
                    'label' => __(DaycareAttendance::STATUSES[$a->status] ?? $a->status), 'color' => ClassAttendance::COLORS[$a->status] ?? 'secondary']));
        }

        return view('parent.home', [
            'children' => $children,
            'child' => $child,
            'week' => \App\Support\StudentTimetable::week($child, $weekStart = \App\Support\WeekTimetable::monday($request->query('week'))),
            'weekStart' => $weekStart,
            'makeups' => MakeupLesson::allBranches()->with(['teacher', 'oneToOneClass'])->where('student_id', $child->id)
                ->where('status', 'scheduled')->whereDate('makeup_date', '>=', now()->toDateString())->get()->toBase()
                ->concat(\App\Models\SecondaryMakeup::comingFor($child->id))->sortBy(fn ($m) => $m->makeup_date->toDateString().' '.$m->start_time)->values(),
            'attendance' => $attendance->sortByDesc(fn ($a) => $a['date']->format('Y-m-d'))->values(),
            // A bill shows once it is marked Sent (or paid): before that the amount may still change.
            'bills' => Account::allBranches()->with('month')->where('student_id', $child->id)
                ->where(fn ($q) => $q->whereNotNull('sent')->orWhereNotNull('paid'))->get()
                ->filter(fn ($b) => $b->month)->sortByDesc(fn ($b) => sprintf('%04d%02d', $b->month->year, $b->month->month))->take(12)->values(),
            'comments' => ($comments = \App\Models\StudentComment::forStudent($child->id, request()->boolean('older_comments')))[0],
            'olderComments' => $comments[1],
            'hasBoth' => self::hasBoth($child),
            'hasOneToOne' => \App\Models\OneToOneClass::allBranches()->where('student_id', $child->id)->where('is_active', true)->exists(),
            'leaves' => StudentLeave::allBranches()->where('student_id', $child->id)->whereDate('end_date', '>=', now()->subMonths(2))
                ->orderByDesc('start_date')->get(),
        ]);
    }

    /** Print-friendly weekly timetable of one child. */
    public function timetable(Request $request, int $student)
    {
        $child = $this->child($request, $student);

        $monday = \App\Support\WeekTimetable::monday($request->query('week'));

        return view('student.timetable', ['student' => $child, 'week' => \App\Support\StudentTimetable::week($child, $monday),
            'back' => route('parent.home', ['child' => $child->id]), 'weekStart' => $monday]);
    }

    /** Receipt data (for the PDF) of a paid bill of one of the parent's children. */
    public function receipt(Request $request, int $account)
    {
        $account = Account::allBranches()->with(['month', 'student'])->findOrFail($account);
        $this->child($request, $account->student_id);
        abort_unless($account->paid, 404);

        return ReceiptController::receiptData($account, array_keys(ReceiptController::ITEMS))[0];
    }

    public function storeLeave(Request $request, int $student)
    {
        $child = $this->child($request, $student);
        $data = $request->validate([
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date', 'before:'.now()->addMonths(3)->toDateString()],
            'reason' => ['required', 'string', 'max:255'],
            'covers' => ['nullable', 'in:'.implode(',', array_keys(StudentLeave::COVERS))],
        ]);
        // Only a child with both daycare and a 1-to-1 class chooses; otherwise the leave is for what the child has.
        $data['covers'] = self::hasBoth($child) && in_array($data['covers'] ?? null, ['one_to_one', 'daycare'], true) ? $data['covers'] : null;

        $leave = new StudentLeave($data + ['student_id' => $child->id, 'applied_by' => $request->user()->id]);
        if ($same = $leave->sameDays()) {
            return back()->withInput()->withErrors(['start_date' => __(':name already has leave on these days (:dates).', ['name' => $child->name, 'dates' => $same->dateRange()])]);
        }
        $leave->branch_id = $child->branch_id;
        $makeups = DB::transaction(function () use ($leave) {
            $leave->save();
            $leave->markAttendance();

            return $leave->releaseMakeups();
        });

        // The child's 1-to-1 and secondary teachers with a lesson in those days, the branch admins and every Super Admin are told.
        $teacherIds = collect(\App\Models\OneToOneClass::allBranches()->where('student_id', $child->id)->where('is_active', true)->get())
            ->filter(fn ($c) => collect(\Carbon\CarbonPeriod::create($leave->start_date, $leave->end_date))->contains(fn ($d) => $d->dayOfWeekIso === (int) $c->day))
            ->pluck('teacher_id')->unique();
        foreach (\Carbon\CarbonPeriod::create($leave->start_date, $leave->end_date) as $d) {
            $teacherIds = $teacherIds->merge($leave->secondaryClassesOn($child->id, $d)->pluck('teacher_id'));
        }
        if (! $leave->coversOneToOne()) $teacherIds = collect();
        $teachers = \App\Models\User::allBranches()->whereIn('id', $teacherIds->concat($makeups['teachers']))->where('is_active', 1)->get();
        $admins = self::adminsFor($child);
        foreach ($teachers as $t) $t->notify(new \App\Notifications\StudentLeaveApplied($leave, route('dashboard'), $makeups['back']));
        foreach ($admins as $a) $a->notify(new \App\Notifications\StudentLeaveApplied($leave, route('dashboard'), $makeups['back']));

        return redirect()->to(route('parent.home', ['child' => $child->id]).'#leave')->with('success', __('Leave applied for :name.', ['name' => $child->name]));
    }

    /** True when the child is in daycare and has an active 1-to-1 or secondary class, so leave can be for one of them. */
    public static function hasBoth(Student $child): bool
    {
        return (bool) $child->daycare && (\App\Models\OneToOneClass::allBranches()->where('student_id', $child->id)->where('is_active', true)->exists()
            || (\App\Models\SecondaryClass::ready() && \App\Models\SecondaryEnrolment::allBranches()->where('student_id', $child->id)
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->exists()));
    }

    /** Cancel a leave that has not started yet. */
    public function destroyLeave(Request $request, int $leave)
    {
        $leave = StudentLeave::allBranches()->findOrFail($leave);
        $child = $this->child($request, $leave->student_id);
        if ($leave->start_date->lte(today())) {
            return back()->with('error', __('This leave has already started. Please contact the centre.'));
        }

        $makeups = DB::transaction(function () use ($leave) {
            $leave->unmarkAttendance();
            $leave->delete();

            return $leave->cancelMakeups();
        });
        // The admins, and the teachers whose make-up is off, are told.
        $teachers = \App\Models\User::allBranches()->whereIn('id', $makeups['teachers'])->where('is_active', 1)->get();
        foreach (self::adminsFor($child)->concat($teachers)->unique('id') as $u) {
            $u->notify(new \App\Notifications\StudentLeaveCancelled($leave, $makeups['cancelled'], $makeups['kept']));
        }

        return redirect()->to(route('parent.home', ['child' => $child->id]).'#leave')->with('success', __('Leave cancelled.'));
    }

    /** The admins of the child's branch and every Super Admin. */
    private static function adminsFor(Student $child): \Illuminate\Support\Collection
    {
        return \App\Models\User::adminsOfBranch($child->branch_id)->where('is_active', 1)->get()
            ->merge(\App\Models\User::allBranches()->where('role', 'superadmin')->where('is_active', 1)->get());
    }

    /** One of the logged-in parent's own children, or 404. */
    private function child(Request $request, int $studentId): Student
    {
        abort_unless($request->user()->isParent(), 403);

        return $request->user()->children()->findOrFail($studentId);
    }
}
