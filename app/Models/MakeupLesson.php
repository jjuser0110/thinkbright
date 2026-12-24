<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;

/**
 * A missed 1-to-1 lesson and how it is made up. Rows are found by sync(): from approved
 * teacher leave, and from lessons marked Absent / On leave / Cancelled. The admin only picks the plan.
 */
class MakeupLesson extends Model
{
    use Concerns\BelongsToBranch;

    public const REASONS = ['teacher_leave' => 'Teacher on leave', 'student_leave' => 'Student on leave', 'student_absent' => 'Student absent', 'lesson_cancelled' => 'Lesson cancelled'];

    /** Short tag for lists: [label, colour class]. */
    public const REASON_TAGS = ['teacher_leave' => ['Teacher leave', 'bg-gradient-warning'], 'student_leave' => ['Student leave', 'bg-gradient-info'],
        'student_absent' => ['Absent', 'bg-gradient-secondary'], 'lesson_cancelled' => ['Cancelled', 'bg-gradient-dark']];

    public const PLANS = ['makeup' => 'Make-up on another day', 'cover' => 'Cover teacher, same time', 'none' => 'Cancel, no make-up'];

    public const STATUSES = ['waiting' => 'To arrange', 'scheduled' => 'Arranged', 'done' => 'Done', 'skipped' => 'No make-up'];

    /** How far back sync() looks for missed lessons. */
    public const LOOK_BACK_DAYS = 60;

    protected $fillable = [
        'one_to_one_class_id', 'student_id', 'missed_date', 'reason', 'leave_application_id',
        'plan', 'makeup_date', 'start_time', 'end_time', 'teacher_id', 'status', 'attendance', 'marked_by', 'note',
        'deduct_amount', 'apply_month',
    ];

    protected $casts = ['missed_date' => 'date', 'makeup_date' => 'date'];

    /** Month the student was absent (YYYY-MM). */
    public function absentMonth(): string
    {
        return $this->missed_date->format('Y-m');
    }

    /** Default month a cancellation is deducted from: the month after the absence (already paid). */
    public function nextMonth(): string
    {
        return $this->missed_date->copy()->startOfMonth()->addMonth()->format('Y-m');
    }

    /** Total cancelled-lesson deductions on a student's bill for a month. */
    public static function deductionsFor(int $studentId, int $year, int $month): float
    {
        return (float) collect(self::deductionLines($studentId, $year, $month))->sum('amount');
    }

    /**
     * Lessons with no make-up taken off a student's bill for a month, e.g.
     * ['subject' => 'BI', 'date' => '16 Jan 2027', 'amount' => 55.0].
     *
     * @return list<array{subject: string, date: string, amount: float}>
     */
    public static function deductionLines(int $studentId, int $year, int $month): array
    {
        return self::allBranches()->with('oneToOneClass')->where('student_id', $studentId)->where('plan', 'none')
            ->where('apply_month', sprintf('%04d-%02d', $year, $month))->orderBy('missed_date')->get()
            ->reject(fn (self $m) => $m->alreadyOffBill())
            ->map(fn (self $m) => ['subject' => $m->oneToOneClass?->subject ?? '1-to-1', 'date' => $m->missed_date->format('j M Y'), 'amount' => (float) $m->deduct_amount])
            ->values()->all();
    }

    /** The bill a no make-up goes on: never the lesson's own month (paid in advance), and never a paid one. */
    public function billMonthFrom(?string $chosen): string
    {
        $month = max((string) $chosen, $this->nextMonth());

        return $this->student_id ? \App\Support\FeeBreakdown::firstUnpaidMonth($this->student_id, $month) : $month;
    }

    /**
     * True when the missed month's bill already left this lesson out: before fees went "changes on the next
     * bill", bills by attendance took cancelled lessons off their own month. It must not come off again.
     */
    public function alreadyOffBill(): bool
    {
        return Setting::billByAttendance()
            && $this->missed_date->format('Y-m') < \App\Support\FeeBreakdown::nextMonthRuleSince()->format('Y-m')
            && ClassAttendance::allBranches()->where('attendable_type', OneToOneClass::class)
                ->where('attendable_id', $this->one_to_one_class_id)->where('status', 'cancelled')
                ->whereDate('date', $this->missed_date)->exists();
    }

    public function oneToOneClass()
    {
        return $this->belongsTo(OneToOneClass::class)->withoutGlobalScope(BranchScope::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id')->withoutGlobalScope(BranchScope::class);
    }

    /** The arranged make-up or cover cannot take place: arrange it again, with the reason in the note. */
    public function backToArrange(string $note): void
    {
        $this->update(['status' => 'waiting', 'plan' => null, 'makeup_date' => null, 'start_time' => null, 'end_time' => null, 'teacher_id' => null,
            'attendance' => null, 'deduct_amount' => null, 'apply_month' => null, 'note' => $note] + self::marker(null));
    }

    /** Same branch as the class (the student's branch). */
    public function inheritedBranchId(): ?int
    {
        return $this->one_to_one_class_id
            ? OneToOneClass::allBranches()->whereKey($this->one_to_one_class_id)->value('branch_id')
            : null;
    }

    public function markedBy()
    {
        return $this->belongsTo(User::class, 'marked_by')->withoutGlobalScope(BranchScope::class);
    }

    /** False until the "marked by" migration has run. */
    public static function hasMarker(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('makeup_lessons', 'marked_by');
    }

    /** Who marked the attendance, to save with it (nothing before the migration). */
    public static function marker(?int $userId): array
    {
        return self::hasMarker() ? ['marked_by' => $userId] : [];
    }

    public function reasonLabel(): string
    {
        return __(self::REASONS[$this->reason] ?? $this->reason);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function timeRange(): string
    {
        return $this->start_time ? substr($this->start_time, 0, 5).' – '.substr($this->end_time, 0, 5) : '';
    }

    /** A teacher's coming make-up / cover lessons (today on). */
    public static function forTeacher(int $teacherId)
    {
        return self::allBranches()->with(['student', 'oneToOneClass'])->where('teacher_id', $teacherId)->where('status', 'scheduled')
            ->whereDate('makeup_date', '>=', now()->toDateString())->orderBy('makeup_date')->orderBy('start_time')->get();
    }

    /** A teacher's make-up / cover lessons of the last week up to today, to take attendance. */
    public static function recentForTeacher(int $teacherId, int $days = 7)
    {
        return self::allBranches()->with(['student', 'oneToOneClass'])->where('teacher_id', $teacherId)
            ->whereBetween('makeup_date', [now()->subDays($days)->toDateString(), now()->toDateString()])
            ->where(fn ($q) => $q->where('status', 'scheduled')->orWhereNotNull('attendance'))->get();
    }

    /**
     * The 1-to-1 Attendance list with the make-up and cover lessons in it, marked on the make-up itself.
     * An arranged teacher-leave lesson leaves its old row (nobody taught it then), unless that one was marked.
     * Expects rows with 'marked' and 'counts'; $teacherId: only what this teacher teaches.
     */
    public static function addToAttendance(\Illuminate\Support\Collection $rows, ?int $teacherId, $from, $to, bool $allBranches = false): \Illuminate\Support\Collection
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $key = fn ($classId, $date) => $classId.':'.$date->toDateString();
        $lessons = ($allBranches ? self::allBranches() : self::query())->with(['oneToOneClass.student', 'teacher', 'markedBy'])
            ->where(fn ($q) => $q->whereIn('status', ['scheduled', 'done', 'skipped'])->orWhere('attendance', 'absent'))
            ->where(fn ($q) => $q->whereBetween('missed_date', $range)->orWhereBetween('makeup_date', $range))->get()
            ->filter(fn (self $m) => $m->oneToOneClass);

        $replaced = $lessons->where('reason', 'teacher_leave')->map(fn (self $m) => $key($m->one_to_one_class_id, $m->missed_date));
        $rows = $rows->reject(fn ($r) => $r['marked']->isEmpty() && $replaced->contains($key($r['class']->id, $r['date'])));
        $have = $rows->map(fn ($r) => $key($r['class']->id, $r['date']));

        $added = $lessons->filter(fn (self $m) => $m->makeup_date && $m->status !== 'skipped' && $m->makeup_date->betweenIncluded($from, $to)
                && (! $teacherId || (int) $m->teacher_id === $teacherId)
                // A covered lesson already marked in the class's own attendance: once only.
                && ! ($m->isCover() && $have->contains($key($m->one_to_one_class_id, $m->makeup_date))))
            ->map(function (self $m) {
                // Shown at the make-up time, with its teacher.
                $class = (clone $m->oneToOneClass)->forceFill(['start_time' => $m->start_time, 'end_time' => $m->end_time])->setRelation('teacher', $m->teacher);
                $marked = collect($m->attendance ? [(new ClassAttendance)->forceFill(['status' => $m->attendance, 'updated_at' => $m->updated_at])->setRelation('markedBy', $m->markedBy)] : []);

                return ['date' => $m->makeup_date->copy(), 'class' => $class, 'makeup' => $m, 'marked' => $marked, 'counts' => $marked->countBy('status')];
            });

        return $rows->concat($added)->values();
    }

    /** It has started, and it is arranged, marked, or marked Absent and not arranged again yet. */
    public function canBeMarked(): bool
    {
        return $this->makeup_date && \App\Support\ClassSessions::begun($this->makeup_date, $this->start_time)
            && (in_array($this->status, ['scheduled', 'done'], true) || ($this->status === 'waiting' && $this->attendance === 'absent'));
    }

    /** Taught at the missed lesson's own time (still known after an Absent, which clears the plan). */
    public function isCover(): bool
    {
        return $this->plan ? $this->plan === 'cover'
            : (bool) $this->makeup_date?->isSameDay($this->missed_date) && $this->timeRange() === $this->oneToOneClass?->timeRange();
    }

    /**
     * Add the missed lessons that are not listed yet, and drop waiting ones whose cause is
     * gone (leave cancelled, attendance changed). Lessons already planned are never touched.
     */
    public static function sync(): void
    {
        $from = now()->subDays(self::LOOK_BACK_DAYS)->startOfDay();
        $found = [];

        // Every branch at once (like SecondaryMakeup): a student who moved branch may still have a teacher of the old one.
        // 1. Teacher on approved leave: every lesson of theirs on those days (a half day: in that half).
        $leaves = LeaveApplication::allBranches()->where('status', 'approved')->whereDate('end_date', '>=', $from)->get();
        foreach ($leaves as $leave) {
            foreach ($leave->oneToOneLessons($from) as $lesson) {
                $found[] = self::listMissed($lesson['class'], $lesson['date']->toDateString(), 'teacher_leave', $leave->id);
            }
        }

        // 2. Student marked Absent or On leave, or the lesson marked Cancelled.
        $marks = ClassAttendance::allBranches()->with('attendable')->where('attendable_type', OneToOneClass::class)
            ->whereIn('status', ['absent', 'leave', 'cancelled'])->whereDate('date', '>=', $from)->get();
        foreach ($marks as $mark) {
            if ($mark->attendable) {
                $found[] = self::listMissed($mark->attendable, $mark->date->toDateString(),
                    ['cancelled' => 'lesson_cancelled', 'leave' => 'student_leave'][$mark->status] ?? 'student_absent', null);
            }
        }

        self::allBranches()->where('status', 'waiting')->whereDate('missed_date', '>=', $from)
            ->whereNotIn('id', array_filter($found))->delete();
    }

    /**
     * The 1-to-1 lessons a teacher has between two dates (e.g. the days of a leave).
     *
     * @return array<int, array{date: \Carbon\Carbon, class: OneToOneClass}>
     */
    public static function lessonsDuring(int $teacherId, $start, $end): array
    {
        $classes = ClassTermChange::whereTaughtBy(OneToOneClass::allBranches()->with('student'), $teacherId)->where('is_active', true)->orderBy('start_time')->get();
        ClassTermChange::preload($classes);
        $lessons = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            foreach ($classes as $class) {
                if (ClassTermChange::teacherOn($class, $day) !== $teacherId) continue;   // another teacher's then
                if (\App\Support\ClassSessions::dayOn($class, $day) !== $day->dayOfWeekIso) continue;
                if ($class->start_date && $class->start_date->gt($day)) continue;
                if ($class->end_date && $class->end_date->lt($day)) continue;
                $lessons[] = ['date' => $day->copy(), 'class' => $class];
            }
        }

        return $lessons;
    }

    private static function listMissed(OneToOneClass $class, string $date, string $reason, ?int $leaveId): ?int
    {
        $row = self::allBranches()->firstOrNew(['one_to_one_class_id' => $class->id, 'missed_date' => $date]);
        if (! $row->exists) {
            $row->fill(['student_id' => $class->student_id, 'reason' => $reason, 'leave_application_id' => $leaveId, 'status' => 'waiting'])->save();
        } elseif ($row->status === 'waiting' && $row->reason !== $reason && $reason !== 'teacher_leave' && $row->reason !== 'teacher_leave') {
            $row->update(['reason' => $reason]); // the mark changed (e.g. Absent → On leave)
        }

        return $row->id;
    }
}
