<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use App\Support\ClassSessions;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * A missed secondary (group) lesson and how it is made up. Rows are found by sync():
 *   whole class (student_id empty): the teacher is on approved leave, or the lesson was marked Cancelled.
 *     Plan: cover teacher at the same time, a new date / time for the whole class, or no make-up.
 *   one student: marked Absent / On leave. Plan: join another class of the same subject and form
 *     that has a free seat that day, or no make-up.
 * The make-up is taught on the class's own attendance page; commission goes to the teacher who taught it.
 */
class SecondaryMakeup extends Model
{
    use Concerns\BelongsToBranch;

    public const CLASS_PLANS = ['cover' => 'Cover teacher, same time', 'makeup' => 'Whole class on another day', 'none' => 'Cancel, no make-up'];

    public const STUDENT_PLANS = ['join' => 'Join another class (same subject and form)', 'none' => 'No make-up'];

    protected $fillable = ['secondary_class_id', 'student_id', 'missed_date', 'reason', 'leave_application_id', 'plan', 'makeup_date',
        'start_time', 'end_time', 'teacher_id', 'join_class_id', 'status', 'note', 'deduct_amount', 'apply_month'];

    protected $casts = ['missed_date' => 'date', 'makeup_date' => 'date'];

    private static ?bool $ready = null;

    private static ?bool $canDeduct = null;

    /** False until the deduction columns exist (php artisan migrate), so bills never break before that. */
    public static function canDeduct(): bool
    {
        return self::$canDeduct ??= self::ready() && Schema::hasColumn('secondary_makeups', 'apply_month') && Schema::hasColumn('secondary_makeups', 'deduct_amount');
    }

    /** False until the table exists (before php artisan migrate). */
    public static function ready(): bool
    {
        return self::$ready ??= SecondaryClass::ready() && Schema::hasTable('secondary_makeups');
    }

    public function secondaryClass()
    {
        return $this->belongsTo(SecondaryClass::class)->withoutGlobalScope(BranchScope::class);
    }

    public function joinClass()
    {
        return $this->belongsTo(SecondaryClass::class, 'join_class_id')->withoutGlobalScope(BranchScope::class);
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
        $this->update(['status' => 'waiting', 'plan' => null, 'join_class_id' => null, 'makeup_date' => null, 'start_time' => null, 'end_time' => null,
            'teacher_id' => null, 'note' => $note]);
        if ($this->isWholeClass() && $this->secondaryClass) {
            self::followLesson($this->secondaryClass, $this->missed_date);
        }
    }

    public function inheritedBranchId(): ?int
    {
        return SecondaryClass::allBranches()->whereKey($this->secondary_class_id)->value('branch_id');
    }

    public function isWholeClass(): bool
    {
        return ! $this->student_id;
    }

    public function plans(): array
    {
        return $this->isWholeClass() ? self::CLASS_PLANS : self::STUDENT_PLANS;
    }

    public function reasonLabel(): string
    {
        return __(MakeupLesson::REASONS[$this->reason] ?? $this->reason);
    }

    public function statusLabel(): string
    {
        return __(MakeupLesson::STATUSES[$this->status] ?? $this->status);
    }

    public function timeRange(): string
    {
        return $this->start_time ? substr($this->start_time, 0, 5).' – '.substr($this->end_time, 0, 5) : '';
    }

    /** Where and when the make-up is: "Cover: Ben", "Sat 06 Mar 10:00 – 12:00 · Ben", "Joins Maths (Thu) 04 Mar". */
    public function planLine(): string
    {
        return match ($this->plan) {
            'cover' => __('Cover teacher').': '.$this->teacher?->name,
            'makeup' => $this->makeup_date?->format('D d M').' '.$this->timeRange().' · '.$this->teacher?->name,
            'join' => __('Joins :class', ['class' => $this->joinClass?->label() ?? '?']).' · '.$this->makeup_date?->format('D d M'),
            'none' => __('No make-up'),
            default => '—',
        };
    }

    /** Default bill a no make-up comes off: the month after the lesson (that month is already paid). */
    public function nextMonth(): string
    {
        return $this->missed_date->copy()->startOfMonth()->addMonth()->format('Y-m');
    }

    /**
     * Secondary lessons with no make-up that come off a student's bill for the month: the student's own,
     * and whole-class ones of classes the student was in that day. One line per class and day (never twice).
     *
     * @return Collection<int, array{subject: string, date: \Carbon\Carbon, amount: float}>
     */
    public static function deductionsFor(int $studentId, int $year, int $month): Collection
    {
        return self::dueOn($studentId, $year, $month)
            ->unique(fn ($m) => $m->secondary_class_id.':'.$m->missed_date->toDateString())
            ->map(fn ($m) => ['subject' => $m->secondaryClass->subject, 'date' => $m->missed_date, 'amount' => (float) $m->deduct_amount])->values();
    }

    /** What a bill takes off for whole-class lessons when it is paid: their ids, saved in accounts.makeups_used. */
    public static function wholeClassTaken(int $studentId, int $year, int $month): array
    {
        return self::dueOn($studentId, $year, $month)->whereNull('student_id')->pluck('id')->values()->all();
    }

    /** The no make-up rows that come off this student's bill for the month. */
    private static function dueOn(int $studentId, int $year, int $month): Collection
    {
        if (! self::canDeduct()) {
            return collect();
        }
        $classIds = SecondaryEnrolment::allBranches()->where('student_id', $studentId)->pluck('secondary_class_id');
        $ym = sprintf('%04d-%02d', $year, $month);
        // A whole-class row has one month for everyone: for a student whose bill of that month was paid without
        // it, it moves on to the first bill that is not. A paid bill keeps the rows it took (makeups_used).
        $paid = \App\Support\FeeBreakdown::paidBills($studentId);
        $billMonth = function (self $m) use ($paid): string {
            if ($m->student_id) {
                return $m->apply_month;
            }
            if ($took = $paid->search(fn ($b) => in_array($m->id, (array) $b->makeups_used))) {
                return $took;
            }
            $d = Carbon::parse($m->apply_month.'-01');
            // makeups_used is empty (null) only before its migration has run: then by when the bill was saved.
            for ($i = 0; $i < 24 && ($b = $paid->get($d->format('Y-m'))) && ($b->makeups_used !== null || $b->updated_at->lt($m->updated_at)); $i++) {
                $d->addMonth();
            }

            return $d->format('Y-m');
        };

        return self::allBranches()->with('secondaryClass')->where('plan', 'none')->where('apply_month', '<=', $ym)
            ->where(fn ($q) => $q->where('student_id', $studentId)->orWhere(fn ($w) => $w->whereNull('student_id')->whereIn('secondary_class_id', $classIds)))
            ->orderBy('missed_date')->get()
            ->filter(fn ($m) => $billMonth($m) === $ym)
            ->filter(fn ($m) => $m->secondaryClass && ($m->student_id || $m->secondaryClass->studentsOn($m->missed_date)->contains('id', $studentId)));
    }

    // ----- Used by attendance and commission -----

    /** Students joining $class on $date for a make-up (they are not in the class). */
    public static function guestsOn(SecondaryClass $class, CarbonInterface $date): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        return self::allBranches()->with('student')->where('plan', 'join')->where('join_class_id', $class->id)
            ->whereIn('status', ['scheduled', 'done'])->whereDate('makeup_date', $date)->get()->pluck('student')
            ->filter(fn ($s) => $s && ($s->is_active || $date->lte(today())))->values();
    }

    /** A student's coming make-ups (joining another class) and those and covers of the whole classes the student is in. */
    public static function comingFor(int $studentId): Collection
    {
        if (! self::ready()) {
            return collect();
        }
        $classes = SecondaryEnrolment::allBranches()->where('student_id', $studentId)->pluck('secondary_class_id');

        return self::allBranches()->with(['teacher', 'secondaryClass'])->where('status', 'scheduled')->whereDate('makeup_date', '>=', today())
            ->where(fn ($q) => $q->where('student_id', $studentId)->orWhere(fn ($w) => $w->whereNull('student_id')->whereIn('secondary_class_id', $classes)))->get()
            ->filter(fn ($m) => $m->student_id || $m->secondaryClass?->studentsOn($m->missed_date)->contains('id', $studentId))->toBase()->values();
    }

    /** Seats still free in $class on $date (its own students and make-up guests take one each). */
    public static function freeSeats(SecondaryClass $class, CarbonInterface $date, ?int $except = null): int
    {
        $guests = self::ready() ? self::allBranches()->where('plan', 'join')->where('join_class_id', $class->id)
            ->whereIn('status', ['scheduled', 'done'])->whereDate('makeup_date', $date)->when($except, fn ($q) => $q->whereKeyNot($except))->count() : 0;

        return $class->capacity - $class->studentsOn($date)->count() - $guests;
    }

    /** True when the lesson of $class on $date does not take place: moved to another day, no make-up, or marked Cancelled (and not covered). */
    public static function lessonOff(SecondaryClass $class, CarbonInterface $date): bool
    {
        $row = self::ready() ? self::allBranches()->whereNull('student_id')->where('secondary_class_id', $class->id)->whereDate('missed_date', $date)->first() : null;

        return in_array($row?->plan, ['makeup', 'none'], true) || ($row?->plan !== 'cover' && ClassAttendance::allBranches()
            ->where('attendable_type', SecondaryClass::class)->where('attendable_id', $class->id)->whereDate('date', $date)->where('status', 'cancelled')->exists());
    }

    /**
     * After one lesson of $class changed: students booked to join it for a make-up get its cover teacher; when the
     * lesson is off they go back to "To arrange" (not one who was already there). Returns how many went back.
     */
    public static function followLesson(SecondaryClass $class, CarbonInterface $date): int
    {
        $guests = self::ready() ? self::allBranches()->where('plan', 'join')->where('join_class_id', $class->id)
            ->whereIn('status', ['scheduled', 'done'])->whereDate('makeup_date', $date)->get() : collect();
        if ($guests->isEmpty()) {
            return 0;
        }
        if (! self::lessonOff($class, $date)) {
            $teacher = self::teacherOn($class, $date);
            $guests->each(fn ($m) => $m->update(['teacher_id' => $teacher]));

            return 0;
        }
        $marks = ClassAttendance::allBranches()->where('attendable_type', SecondaryClass::class)->where('attendable_id', $class->id)
            ->whereDate('date', $date)->whereIn('student_id', $guests->pluck('student_id'))->get();
        $back = $guests->reject(fn ($m) => $marks->where('student_id', $m->student_id)->whereIn('status', ClassAttendance::ATTENDED)->isNotEmpty());
        foreach ($back as $m) {
            $m->backToArrange(__(':class on :date was moved or cancelled: arrange again.', ['class' => $class->subject.' '.$class->levelName(), 'date' => $date->format('d M')]));
            // Not a lesson of this student any more: a Cancelled mark there would count as a second missed one.
            $marks->where('student_id', $m->student_id)->where('status', 'cancelled')->each->delete();
        }

        return $back->count();
    }

    /** The whole-class make-up of $class taught on $date (plan makeup, on that new date), if any. */
    public static function classMakeupOn(SecondaryClass $class, CarbonInterface $date): ?self
    {
        return self::ready() ? self::allBranches()->whereNull('student_id')->where('plan', 'makeup')->where('secondary_class_id', $class->id)
            ->whereIn('status', ['scheduled', 'done'])->whereDate('makeup_date', $date)->first() : null;
    }

    /** The cover of $class on $date (same day and time, another teacher), if any. */
    public static function coverOn(SecondaryClass $class, CarbonInterface $date): ?self
    {
        return self::ready() ? self::allBranches()->whereNull('student_id')->where('plan', 'cover')->where('secondary_class_id', $class->id)
            ->whereIn('status', ['scheduled', 'done'])->whereDate('missed_date', $date)->first() : null;
    }

    /** Who teaches $class on $date: the cover / make-up teacher, else the class teacher. */
    public static function teacherOn(SecondaryClass $class, CarbonInterface $date): ?int
    {
        return (self::coverOn($class, $date) ?? self::classMakeupOn($class, $date))?->teacher_id ?? ClassTermChange::teacherOn($class, $date);
    }

    /**
     * Fix a list of sessions (['date', 'class']) from $from to $to for whole-class make-ups:
     * a lesson moved to another day or cancelled is taken out, the make-up day is added, and a covered
     * lesson goes to its cover teacher. Each changed session gets 'makeup' => the row.
     * $teacherId: the list is one teacher's (a lesson someone else covers is taken out); null: everyone's.
     */
    public static function adjust(Collection $sessions, ?int $teacherId, CarbonInterface $from, CarbonInterface $to, ?string $type = null): Collection
    {
        if (! self::ready() || $type === 'one-to-one') {
            return $sessions;
        }
        $f = $from->toDateString();
        $t = $to->toDateString();
        $rows = self::allBranches()->with(['secondaryClass.teacher', 'teacher'])->whereNull('student_id')->whereIn('status', ['scheduled', 'done', 'skipped'])
            ->where(fn ($q) => $q->whereBetween('missed_date', [$f, $t])->orWhereBetween('makeup_date', [$f, $t]))->get();
        if ($rows->isEmpty()) {
            return $sessions;
        }
        $byMissed = $rows->keyBy(fn ($m) => $m->secondary_class_id.':'.$m->missed_date->toDateString());

        $out = $sessions->map(function ($s) use ($byMissed, $teacherId) {
            if (! $s['class'] instanceof SecondaryClass || ! $m = $byMissed->get($s['class']->id.':'.$s['date']->toDateString())) {
                return $s;
            }
            if ($m->plan !== 'cover' || ($teacherId && (int) $m->teacher_id !== $teacherId)) {
                return null; // moved, cancelled, or now someone else's lesson
            }

            return $s + ['makeup' => $m];
        })->filter();

        $have = $out->map(fn ($s) => get_class($s['class']).':'.$s['class']->id.':'.$s['date']->toDateString());
        foreach ($rows as $m) {
            if (! $m->secondaryClass || ($teacherId && (int) $m->teacher_id !== $teacherId)) {
                continue;
            }
            $date = $m->plan === 'makeup' ? $m->makeup_date : ($m->plan === 'cover' && $teacherId ? $m->missed_date : null);
            if (! $date || $date->lt($from->copy()->startOfDay()) || $date->gt($to->copy()->endOfDay()) || $have->contains(SecondaryClass::class.':'.$m->secondary_class_id.':'.$date->toDateString())) {
                continue;
            }
            $class = $m->secondaryClass;
            if ($m->plan === 'makeup') {
                // Shown at the make-up time.
                $class = $class->replicate()->forceFill(['start_time' => $m->start_time, 'end_time' => $m->end_time]);
                $class->id = $m->secondary_class_id;
                $class->exists = true;
            }
            $out->push(['date' => $date->copy()->startOfDay(), 'class' => $class, 'makeup' => $m]);
        }

        return $out->sortBy(fn ($s) => $s['date']->format('Y-m-d').' '.$s['class']->start_time)->values();
    }

    // ----- Finding missed lessons -----

    /**
     * Add the missed lessons that are not listed yet, and drop waiting ones whose cause is gone
     * (leave cancelled, attendance changed). Lessons already planned are never touched.
     */
    public static function sync(): void
    {
        if (! self::ready()) {
            return;
        }
        $from = now()->subDays(MakeupLesson::LOOK_BACK_DAYS)->startOfDay();
        $found = [];
        $wholeClass = [];

        // 1. Teacher on approved leave: every secondary lesson of theirs on those days (also coming ones).
        foreach (LeaveApplication::allBranches()->where('status', 'approved')->whereDate('end_date', '>=', $from)->get() as $leave) {
            $classes = ClassTermChange::whereTaughtBy(SecondaryClass::allBranches(), (int) $leave->user_id)->where('is_active', true)->get();
            foreach (ClassSessions::between($classes, $leave->start_date->max($from), $leave->end_date) as $s) {
                if (ClassTermChange::teacherOn($s['class'], $s['date']) !== (int) $leave->user_id
                    || ! $leave->coversLesson($s['date'], $s['class']->start_time, $s['class']->end_time)) {
                    continue; // another teacher's lesson then, or not in the half day
                }
                $found[] = self::listMissed($s['class'], $s['date']->toDateString(), null, 'teacher_leave', $leave->id);
                $wholeClass[$s['class']->id.':'.$s['date']->toDateString()] = true;
            }
        }

        // 2. Marks on a regular lesson: Cancelled = the whole class; Absent / On leave = that student.
        $marks = ClassAttendance::allBranches()->where('attendable_type', SecondaryClass::class)
            ->whereIn('status', ['absent', 'leave', 'cancelled'])->whereDate('date', '>=', $from)->get();
        $classes = SecondaryClass::allBranches()->whereIn('id', $marks->pluck('attendable_id')->unique())->get()->keyBy('id');
        foreach ($marks->where('status', 'cancelled') as $mark) {
            $class = $classes->get($mark->attendable_id);
            $date = $mark->date->toDateString();
            if ($class && ClassSessions::meetsOn($class, $mark->date) && ! isset($wholeClass[$class->id.':'.$date])) {
                $found[] = self::listMissed($class, $date, null, 'lesson_cancelled', null);
                $wholeClass[$class->id.':'.$date] = true;
            }
        }
        foreach ($marks->whereIn('status', ['absent', 'leave']) as $mark) {
            $class = $classes->get($mark->attendable_id);
            $date = $mark->date->toDateString();
            // Only the class's own students on its own day (not a guest at a make-up, not a make-up date).
            if (! $class || isset($wholeClass[$class->id.':'.$date]) || ! ClassSessions::meetsOn($class, $mark->date)
                || ! $class->studentsOn($mark->date)->contains('id', $mark->student_id)) {
                continue;
            }
            $found[] = self::listMissed($class, $date, $mark->student_id, $mark->status === 'leave' ? 'student_leave' : 'student_absent', null);
        }

        self::allBranches()->where('status', 'waiting')->whereDate('missed_date', '>=', $from)->whereNotIn('id', array_filter($found))->delete();
        // A make-up whose day has passed is done (its attendance is on the class's attendance page).
        self::allBranches()->where('status', 'scheduled')->whereDate('makeup_date', '<', today())->update(['status' => 'done']);
    }

    private static function listMissed(SecondaryClass $class, string $date, ?int $studentId, string $reason, ?int $leaveId): ?int
    {
        $row = self::allBranches()->where('secondary_class_id', $class->id)->whereDate('missed_date', $date)
            ->when($studentId, fn ($q) => $q->where('student_id', $studentId), fn ($q) => $q->whereNull('student_id'))->first();
        if (! $row) {
            $row = new self(['secondary_class_id' => $class->id, 'student_id' => $studentId, 'missed_date' => $date, 'reason' => $reason,
                'leave_application_id' => $leaveId, 'status' => 'waiting']);
            $row->branch_id = $class->branch_id;
            $row->save();
        } elseif ($row->status === 'waiting' && $studentId && $row->reason !== $reason) {
            $row->update(['reason' => $reason]);
        }

        return $row->id;
    }
}
