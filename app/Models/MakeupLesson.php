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
        'plan', 'makeup_date', 'start_time', 'end_time', 'teacher_id', 'status', 'attendance', 'note',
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

    /** Same branch as the class (the student's branch). */
    public function inheritedBranchId(): ?int
    {
        return $this->one_to_one_class_id
            ? OneToOneClass::allBranches()->whereKey($this->one_to_one_class_id)->value('branch_id')
            : null;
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
     * Add the missed lessons that are not listed yet, and drop waiting ones whose cause is
     * gone (leave cancelled, attendance changed). Lessons already planned are never touched.
     */
    public static function sync(): void
    {
        $from = now()->subDays(self::LOOK_BACK_DAYS)->startOfDay();
        $found = [];

        // 1. Teacher on approved leave: every lesson of theirs on those days.
        $leaves = LeaveApplication::where('status', 'approved')->whereDate('end_date', '>=', $from)->get();
        foreach ($leaves as $leave) {
            foreach (self::lessonsDuring($leave->user_id, $leave->start_date->max($from), $leave->end_date) as $lesson) {
                $found[] = self::listMissed($lesson['class'], $lesson['date']->toDateString(), 'teacher_leave', $leave->id);
            }
        }

        // 2. Student marked Absent or On leave, or the lesson marked Cancelled.
        $marks = ClassAttendance::with('attendable')->where('attendable_type', OneToOneClass::class)
            ->whereIn('status', ['absent', 'leave', 'cancelled'])->whereDate('date', '>=', $from)->get();
        foreach ($marks as $mark) {
            if ($mark->attendable) {
                $found[] = self::listMissed($mark->attendable, $mark->date->toDateString(),
                    ['cancelled' => 'lesson_cancelled', 'leave' => 'student_leave'][$mark->status] ?? 'student_absent', null);
            }
        }

        self::where('status', 'waiting')->whereDate('missed_date', '>=', $from)
            ->whereNotIn('id', array_filter($found))->delete();
    }

    /**
     * The 1-to-1 lessons a teacher has between two dates (e.g. the days of a leave).
     *
     * @return array<int, array{date: \Carbon\Carbon, class: OneToOneClass}>
     */
    public static function lessonsDuring(int $teacherId, $start, $end): array
    {
        $classes = OneToOneClass::with('student')->where('teacher_id', $teacherId)->where('is_active', true)->orderBy('start_time')->get();
        $lessons = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            foreach ($classes as $class) {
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
        $row = self::firstOrNew(['one_to_one_class_id' => $class->id, 'missed_date' => $date]);
        if (! $row->exists) {
            $row->fill(['student_id' => $class->student_id, 'reason' => $reason, 'leave_application_id' => $leaveId, 'status' => 'waiting'])->save();
        } elseif ($row->status === 'waiting' && $row->reason !== $reason && $reason !== 'teacher_leave' && $row->reason !== 'teacher_leave') {
            $row->update(['reason' => $reason]); // the mark changed (e.g. Absent → On leave)
        }

        return $row->id;
    }
}
