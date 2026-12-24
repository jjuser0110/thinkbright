<?php

namespace App\Http\Controllers;

use App\Models\MakeupLesson;
use App\Models\User;
use App\Support\ClassSessions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin: missed 1-to-1 and secondary lessons and their make-up or cover teacher. */
class MakeupLessonController extends Controller
{
    public function index(Request $request)
    {
        MakeupLesson::sync();
        \App\Models\SecondaryMakeup::sync();

        $status = $request->query('status', 'waiting');
        $status = array_key_exists($status, MakeupLesson::STATUSES) || $status === 'all' ? $status : 'waiting';
        // 1-to-1, Secondary or both.
        $sec = \App\Models\SecondaryMakeup::ready();
        $type = in_array($request->query('type'), ['one_to_one', 'secondary'], true) && $sec ? $request->query('type') : 'all';
        // Filters: why it was missed, the month of the missed lesson, and (from the dashboard) one parent leave.
        $reason = array_key_exists((string) $request->query('reason'), MakeupLesson::REASONS) ? $request->query('reason') : null;
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? \Carbon\Carbon::parse($request->query('month').'-01') : null;
        $leave = $request->filled('leave') ? \App\Models\StudentLeave::with('student')->find($request->integer('leave')) : null;
        $ofLeave = fn ($q) => $q
            ->when($reason, fn ($w) => $w->where('reason', $reason))
            ->when($month, fn ($w) => $w->whereBetween('missed_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()]))
            ->when($leave, fn ($w) => $w->where('reason', 'student_leave')->where('student_id', $leave->student_id)
                ->whereBetween('missed_date', [$leave->start_date->toDateString(), $leave->end_date->toDateString()]));

        $counts = MakeupLesson::selectRaw('status, count(*) as n')->when($type === 'secondary', fn ($q) => $q->whereRaw('1 = 0'))->tap($ofLeave)->groupBy('status')->pluck('n', 'status');
        $secondary = collect();
        if ($sec && $type !== 'one_to_one') {
            $secondary = \App\Models\SecondaryMakeup::with(['secondaryClass.teacher', 'student', 'teacher', 'joinClass'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))->tap($ofLeave)
                ->orderBy($status === 'waiting' ? 'missed_date' : 'updated_at', $status === 'waiting' ? 'asc' : 'desc')->limit(200)->get();
            foreach (\App\Models\SecondaryMakeup::selectRaw('status, count(*) as n')->tap($ofLeave)->groupBy('status')->pluck('n', 'status') as $k => $n) {
                $counts[$k] = ($counts[$k] ?? 0) + $n;
            }
        }

        return view('makeup.index', [
            'lessons' => MakeupLesson::with(['oneToOneClass.teacher', 'student', 'teacher', 'markedBy'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->when($type === 'secondary', fn ($q) => $q->whereRaw('1 = 0'))->tap($ofLeave)
                ->orderBy($status === 'waiting' ? 'missed_date' : 'updated_at', $status === 'waiting' ? 'asc' : 'desc')
                ->paginate(50)->withQueryString(),
            'secondary' => $secondary,
            'counts' => $counts,
            'status' => $status,
            'type' => $type,
            'hasSecondary' => $sec,
            'leave' => $leave,
            'reason' => $reason,
            'month' => $month,
        ]);
    }

    public function edit(MakeupLesson $makeup)
    {
        return view('makeup.edit', [
            'lesson' => $makeup->load(['oneToOneClass.teacher', 'student']),
            'teachers' => User::teachers()->working()->orderBy('name')->get(['id', 'name']),
            // Cover teacher works at the missed lesson's time: who is already taken then, and why.
            'coverBusy' => \App\Support\TeacherBusy::at($makeup->missed_date, $makeup->oneToOneClass->start_time, $makeup->oneToOneClass->end_time, $makeup->id, $makeup->one_to_one_class_id),
        ]);
    }

    public function update(Request $request, MakeupLesson $makeup)
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(MakeupLesson::PLANS))],
            'makeup_date' => ['nullable', 'required_if:plan,makeup', 'date'],
            'start_time' => ['nullable', 'required_if:plan,makeup', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_if:plan,makeup', 'date_format:H:i', 'after:start_time'],
            'teacher_id' => ['nullable', 'required_unless:plan,none', Rule::exists('users', 'id')],
            'note' => ['nullable', 'string', 'max:255'],
            'apply_month' => ['nullable', 'date_format:Y-m'],
        ]);

        $class = $makeup->oneToOneClass;
        if ($data['plan'] === 'makeup') {
            self::stopTooEarly($data['makeup_date'], $makeup);
        }
        if ($data['plan'] === 'none') {
            // Cancelled: the lesson's fee comes off a later bill (default: the month after the absence).
            $data = array_merge($data, ['makeup_date' => null, 'start_time' => null, 'end_time' => null, 'teacher_id' => null, 'status' => 'skipped',
                'deduct_amount' => \App\Support\Commission::lessonPrice($class, $makeup->missed_date->toDateString()), // A month whose bill is already paid passes it on to the first unpaid one.
                'apply_month' => $makeup->billMonthFrom($data['apply_month'] ?? null)]);
        } elseif ($data['plan'] === 'cover') {
            // Same day and time as the missed lesson, only the teacher changes.
            $data = array_merge($data, ['makeup_date' => $makeup->missed_date->toDateString(),
                'start_time' => substr($class->start_time, 0, 5), 'end_time' => substr($class->end_time, 0, 5), 'status' => 'scheduled',
                'deduct_amount' => null, 'apply_month' => null]);
        } else {
            // Replacement lesson: counted in the month it takes place.
            $data = array_merge($data, ['status' => 'scheduled', 'deduct_amount' => null,
                'apply_month' => \Carbon\Carbon::parse($data['makeup_date'])->format('Y-m')]);
        }

        if ($data['plan'] !== 'none' && $data['teacher_id']) {
            // Cover: only the cover teacher's day changes. Replacement: the teacher's and the student's.
            $teacher = \App\Models\User::allBranches()->find($data['teacher_id']);
            if (\App\Models\LeaveApplication::teacherAway($teacher->id, \Carbon\Carbon::parse($data['makeup_date']), $data['start_time'], $data['end_time'])) {
                throw ValidationException::withMessages(['teacher_id' => __(':name is on leave then. Pick another teacher or day.', ['name' => $teacher->name])]);
            }
            $lines = array_map(fn ($l) => $teacher->name.': '.$l, \App\Support\ClassClash::onDate($teacher->id, null,
                $data['makeup_date'], $data['start_time'], $data['end_time'], $class->id, $makeup->id));
            if ($data['plan'] === 'makeup') {
                $lines = array_merge($lines, array_map(fn ($l) => $makeup->student?->name.': '.$l, \App\Support\ClassClash::onDate(null, $makeup->student_id,
                    $data['makeup_date'], $data['start_time'], $data['end_time'], null, $makeup->id)));
            }
            \App\Support\ClassClash::stopUnlessConfirmed($request, $lines);
        }

        // Arranged again: an old Attended / Absent mark belongs to the earlier plan.
        $makeup->update(['attendance' => null] + MakeupLesson::marker(null) + $data);

        return redirect()->route('makeup.index', ['status' => $makeup->status])->with('success', __('Make-up saved.'));
    }

    /** A make-up may come before the missed lesson when that one is still to come, but not on a day already over before it. */
    public static function stopTooEarly(string $date, \Illuminate\Database\Eloquent\Model $makeup): void
    {
        $day = \Carbon\Carbon::parse($date)->startOfDay();
        if ($day->lt($makeup->missed_date->copy()->min(today())) && ! $makeup->makeup_date?->isSameDay($day)) {
            throw ValidationException::withMessages(['makeup_date' => __('The make-up cannot be on a past day before the missed lesson (:date).', ['date' => $makeup->missed_date->format('d M Y')])]);
        }
    }

    /**
     * The teacher marks the make-up: Attended makes it Done; Absent puts it back in Waiting
     * so the admin can arrange it again (or cancel it). A wrong tap can be changed until it is arranged again.
     */
    public function attend(Request $request, int $makeup)
    {
        $makeup = MakeupLesson::allBranches()->findOrFail($makeup);
        $user = $request->user();
        abort_unless($makeup->teacher_id === $user->id || $user->isAdmin(), 403);
        $data = $request->validate(['attendance' => ['required', Rule::in(['present', 'absent'])]]);
        $wasAbsent = $makeup->status === 'waiting' && $makeup->attendance === 'absent';
        if (! $makeup->canBeMarked()) {
            return back()->with('error', $this->notNow($makeup));
        }
        if (ClassSessions::closedFor($user, $makeup->makeup_date)) {
            return back()->with('error', __('Lessons older than :n days can only be changed by the admin.', ['n' => ClassSessions::TEACHER_DAYS]));
        }

        $marker = MakeupLesson::marker($user->id);
        if ($data['attendance'] === 'present') {
            $plan = $makeup->isCover() ? 'cover' : 'makeup';
            $makeup->update(['attendance' => 'present', 'status' => 'done'] + ($wasAbsent ? ['plan' => $plan, 'note' => null,
                'apply_month' => $plan === 'makeup' ? $makeup->makeup_date->format('Y-m') : null] : []) + $marker);
        } else {
            $note = __('Absent at make-up on :date', ['date' => $makeup->makeup_date->format('d M')]);
            $makeup->update(['attendance' => 'absent', 'status' => 'waiting', 'plan' => null, 'note' => $note, 'deduct_amount' => null, 'apply_month' => null] + $marker);
        }

        return back()->withFragment('att-mu-'.$makeup->id)->with('success', __('Attendance saved.'));
    }

    private function notNow(MakeupLesson $makeup): string
    {
        return $makeup->makeup_date?->isToday() && ! ClassSessions::begun($makeup->makeup_date, $makeup->start_time)
            ? __('This lesson starts at :time. Mark Attended or Absent after that.', ['time' => substr($makeup->start_time, 0, 5)])
            : __('This lesson cannot be marked now.');
    }

    /** Mark a scheduled make-up as taught (the student came: the teacher gets the commission), or back to scheduled. */
    public function done(Request $request, MakeupLesson $makeup)
    {
        abort_unless(in_array($makeup->status, ['scheduled', 'done'], true), 422);
        if ($makeup->status === 'scheduled' && ! $makeup->canBeMarked()) {
            return back()->with('error', $this->notNow($makeup));
        }
        $makeup->update($makeup->status === 'done' ? ['status' => 'scheduled', 'attendance' => null] + MakeupLesson::marker(null)
            : ['status' => 'done', 'attendance' => 'present'] + MakeupLesson::marker($request->user()->id));

        return back()->with('success', __('Make-up saved.'));
    }
}
