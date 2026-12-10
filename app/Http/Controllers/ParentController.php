<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ClassAttendance;
use App\Models\DaycareAttendance;
use App\Models\MakeupLesson;
use App\Models\Student;
use App\Models\StudentLeave;
use Illuminate\Http\Request;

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
            'week' => \App\Support\StudentTimetable::week($child),
            'makeups' => MakeupLesson::allBranches()->with(['teacher', 'oneToOneClass'])->where('student_id', $child->id)
                ->where('status', 'scheduled')->whereDate('makeup_date', '>=', now()->toDateString())->orderBy('makeup_date')->get(),
            'attendance' => $attendance->sortByDesc(fn ($a) => $a['date']->format('Y-m-d'))->values(),
            'bills' => Account::allBranches()->with('month')->where('student_id', $child->id)->get()
                ->filter(fn ($b) => $b->month)->sortByDesc(fn ($b) => sprintf('%04d%02d', $b->month->year, $b->month->month))->take(12)->values(),
            'comments' => ($comments = \App\Models\StudentComment::forStudent($child->id, request()->boolean('older_comments')))[0],
            'olderComments' => $comments[1],
            'leaves' => StudentLeave::allBranches()->where('student_id', $child->id)->whereDate('end_date', '>=', now()->subMonths(2))
                ->orderByDesc('start_date')->get(),
        ]);
    }

    /** Print-friendly weekly timetable of one child. */
    public function timetable(Request $request, int $student)
    {
        $child = $this->child($request, $student);

        $monday = \App\Support\WeekTimetable::monday($request->query('week'));

        return view('student.timetable', ['student' => $child, 'week' => \App\Support\StudentTimetable::week($child),
            'back' => route('parent.home', ['child' => $child->id]),
            // Any week with real dates, always up to date.
            'weekStart' => $monday, 'weekRows' => \App\Support\WeekTimetable::rows($monday, null)->where('student_id', $child->id)->values()]);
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
        ]);

        $leave = new StudentLeave($data + ['student_id' => $child->id, 'applied_by' => $request->user()->id]);
        $leave->branch_id = $child->branch_id;
        $leave->save();
        $leave->markAttendance();

        // The child's 1-to-1 teachers with a lesson in those days, and the branch admins, are told.
        $teacherIds = collect(\App\Models\OneToOneClass::allBranches()->where('student_id', $child->id)->where('is_active', true)->get())
            ->filter(fn ($c) => collect(\Carbon\CarbonPeriod::create($leave->start_date, $leave->end_date))->contains(fn ($d) => $d->dayOfWeekIso === (int) $c->day))
            ->pluck('teacher_id')->unique();
        $teachers = \App\Models\User::allBranches()->whereIn('id', $teacherIds)->where('is_active', 1)->get();
        $admins = \App\Models\User::allBranches()->whereIn('role', ['admin'])->where('branch_id', $child->branch_id)->where('is_active', 1)->get();
        foreach ($teachers as $t) $t->notify(new \App\Notifications\StudentLeaveApplied($leave, route('my_classes.index')));
        foreach ($admins as $a) $a->notify(new \App\Notifications\StudentLeaveApplied($leave, route('dashboard')));

        return redirect()->route('parent.home', ['child' => $child->id])->with('success', __('Leave applied for :name.', ['name' => $child->name]));
    }

    /** Cancel a leave that has not started yet. */
    public function destroyLeave(Request $request, int $leave)
    {
        $leave = StudentLeave::allBranches()->findOrFail($leave);
        $child = $this->child($request, $leave->student_id);
        if ($leave->start_date->lte(today())) {
            return back()->with('error', __('This leave has already started. Please contact the centre.'));
        }

        $leave->unmarkAttendance();
        $leave->delete();

        return redirect()->route('parent.home', ['child' => $child->id])->with('success', __('Leave cancelled.'));
    }

    /** One of the logged-in parent's own children, or 404. */
    private function child(Request $request, int $studentId): Student
    {
        abort_unless($request->user()->isParent(), 403);

        return $request->user()->children()->findOrFail($studentId);
    }
}
