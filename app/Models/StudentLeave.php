<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Leave a parent applies for their child. Applying marks the child "On leave" in attendance
 * (1-to-1 lessons, secondary lessons and daycare) on those days, so the lessons go to the make-up list.
 */
class StudentLeave extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['student_id', 'start_date', 'end_date', 'reason', 'covers', 'applied_by'];

    /** What the leave is for. Empty (null) means both, as every leave did before this choice existed. */
    public const COVERS = ['both' => 'Both', 'one_to_one' => 'Classes only (1-to-1 and secondary)', 'daycare' => 'Daycare only (with lunch and transport)'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class);
    }

    public function appliedBy()
    {
        return $this->belongsTo(User::class, 'applied_by')->withoutGlobalScope(BranchScope::class);
    }

    public function inheritedBranchId(): ?int
    {
        return $this->student_id ? Student::allBranches()->whereKey($this->student_id)->value('branch_id') : null;
    }

    public function coversOneToOne(): bool
    {
        return in_array($this->covers, [null, '', 'both', 'one_to_one'], true);
    }

    public function coversDaycare(): bool
    {
        return in_array($this->covers, [null, '', 'both', 'daycare'], true);
    }

    /** Short label when the leave is for one service only; null when it is for both. */
    public function coversLabel(): ?string
    {
        return match ($this->covers) { 'one_to_one' => __('Classes only'), 'daycare' => __('Daycare only'), default => null };
    }

    /** Leave that applies to 1-to-1 classes. */
    public function scopeForOneToOne($query)
    {
        return $query->where(fn ($q) => $q->whereNull('covers')->orWhereIn('covers', ['', 'both', 'one_to_one']));
    }

    /** Leave that applies to daycare (and so lunch and transport). */
    public function scopeForDaycare($query)
    {
        return $query->where(fn ($q) => $q->whereNull('covers')->orWhereIn('covers', ['', 'both', 'daycare']));
    }

    public function dateRange(): string
    {
        return $this->start_date->equalTo($this->end_date)
            ? $this->start_date->format('d M Y')
            : $this->start_date->format('d M').' – '.$this->end_date->format('d M Y');
    }

    /** Mark the child On leave on each day of this leave (or only $from to $to). Days already marked are left alone. */
    public function markAttendance(?\Carbon\CarbonInterface $from = null, ?\Carbon\CarbonInterface $to = null): void
    {
        $from = $from ? $this->start_date->max($from) : $this->start_date;
        $to = $to ? $this->end_date->min($to) : $this->end_date;
        $student = Student::allBranches()->findOrFail($this->student_id);
        $classes = $this->coversOneToOne() ? OneToOneClass::allBranches()->where('student_id', $student->id)->where('is_active', true)->get() : collect();
        $note = __('Leave from parent').': '.$this->reason;

        DB::transaction(function () use ($student, $classes, $note, $from, $to) {
            foreach (CarbonPeriod::create($from, $to) as $day) {
                foreach ($classes as $class) {
                    if (\App\Support\ClassSessions::dayOn($class, $day) !== $day->dayOfWeekIso) continue;
                    if ($class->start_date && $class->start_date->gt($day)) continue;
                    if ($class->end_date && $class->end_date->lt($day)) continue;
                    $row = ClassAttendance::allBranches()->firstOrNew(['attendable_type' => OneToOneClass::class,
                        'attendable_id' => $class->id, 'date' => $day->toDateString(), 'student_id' => $student->id]);
                    if (! $row->exists) {
                        $row->fill(['status' => 'leave', 'note' => $note, 'marked_by' => $this->applied_by])->save();
                    }
                }
                foreach ($this->secondaryClassesOn($student->id, $day) as $class) {
                    $row = ClassAttendance::allBranches()->firstOrNew(['attendable_type' => SecondaryClass::class,
                        'attendable_id' => $class->id, 'date' => $day->toDateString(), 'student_id' => $student->id]);
                    if (! $row->exists) {
                        $row->branch_id = $class->branch_id;
                        $row->fill(['status' => 'leave', 'note' => $note, 'marked_by' => $this->applied_by])->save();
                    }
                }
                // Daycare services (daycare, bath, meals, transport) are billed by these marks: lunch-only students too.
                $takesDaycare = $student->daycare || $student->bath_lunch || $student->bath || $student->lunch || $student->tea_break || $student->transport;
                if ($takesDaycare && $this->coversDaycare() && $day->isWeekday()) {
                    $row = DaycareAttendance::allBranches()->firstOrNew(['student_id' => $student->id, 'date' => $day->toDateString()]);
                    if (! $row->exists) {
                        $row->fill(['status' => 'leave', 'note' => $note, 'marked_by' => $this->applied_by])->save();
                    }
                }
            }
        });
    }

    /**
     * Make-ups booked on days of this leave (it covers classes): the student's own go back to "To arrange".
     * A whole-class make-up stays, its teacher only has to know.
     *
     * @return array{back: int, teachers: \Illuminate\Support\Collection} teachers: ids to tell
     */
    public function releaseMakeups(): array
    {
        if (! $this->coversOneToOne()) {
            return ['back' => 0, 'teachers' => collect()];
        }
        $on = fn ($q) => $q->where('status', 'scheduled')->whereDate('makeup_date', '>=', $this->start_date)->whereDate('makeup_date', '<=', $this->end_date);
        $own = $on(MakeupLesson::allBranches())->where('student_id', $this->student_id)->get()->toBase()
            ->concat(SecondaryMakeup::ready() ? $on(SecondaryMakeup::allBranches())->where('student_id', $this->student_id)->get() : [])
            ->reject(fn ($m) => \App\Support\ClassSessions::begun($m->makeup_date, $m->start_time));
        $teachers = $own->pluck('teacher_id');
        if (SecondaryMakeup::ready()) {
            $classes = SecondaryEnrolment::allBranches()->where('student_id', $this->student_id)->pluck('secondary_class_id');
            $teachers = $teachers->concat($on(SecondaryMakeup::allBranches()->with('secondaryClass'))->whereNull('student_id')->where('plan', 'makeup')
                ->whereIn('secondary_class_id', $classes)->get()
                ->filter(fn ($m) => $m->secondaryClass?->studentsOn($m->missed_date)->contains('id', $this->student_id))->pluck('teacher_id'));
        }
        $own->each(fn ($m) => $m->backToArrange(__('On leave on the make-up day :date: arrange again.', ['date' => $m->makeup_date->format('d M')])));

        return ['back' => $own->count(), 'teachers' => $teachers->filter()->unique()->values()];
    }

    /** Another leave of this student for (some of) the same days and services, if any. */
    public function sameDays(): ?self
    {
        return self::allBranches()->where('student_id', $this->student_id)->when($this->exists, fn ($q) => $q->whereKeyNot($this->id))
            ->whereDate('start_date', '<=', $this->end_date)->whereDate('end_date', '>=', $this->start_date)->get()
            ->first(fn ($l) => ($l->coversOneToOne() && $this->coversOneToOne()) || ($l->coversDaycare() && $this->coversDaycare()));
    }

    /**
     * Give each leave makeupCounts: its lessons on the Make-up list (1-to-1 and secondary) counted by status.
     * Run MakeupLesson::sync() / SecondaryMakeup::sync() first.
     */
    public static function addMakeupCounts(\Illuminate\Support\Collection $leaves): void
    {
        // Make-up rows the leaves made (1-to-1 and secondary): their statuses, per leave.
        $rows = collect();
        if ($leaves->isNotEmpty()) {
            $range = [$leaves->min('start_date')->toDateString(), $leaves->max('end_date')->toDateString()];
            $pick = fn ($q) => $q->where('reason', 'student_leave')->whereIn('student_id', $leaves->pluck('student_id')->unique())->whereBetween('missed_date', $range);
            $rows = \App\Models\MakeupLesson::query()->tap($pick)->get(['student_id', 'missed_date', 'status'])
                ->concat(\App\Models\SecondaryMakeup::ready() ? \App\Models\SecondaryMakeup::query()->tap($pick)->get(['student_id', 'missed_date', 'status']) : []);
        }
        $leaves->each(fn ($l) => $l->makeupCounts = $rows->filter(fn ($r) => $r->student_id === $l->student_id
            && $r->missed_date->between($l->start_date, $l->end_date))->countBy('status'));
    }

    /** The secondary classes the student is in that meet on $day (when this leave is for classes). */
    public function secondaryClassesOn(int $studentId, \Carbon\CarbonInterface $day): \Illuminate\Support\Collection
    {
        if (! $this->coversOneToOne() || ! SecondaryClass::ready()) {
            return collect();
        }

        return SecondaryEnrolment::allBranches()->with('secondaryClass')->where('student_id', $studentId)
            ->whereDate('start_date', '<=', $day)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $day))->get()
            ->pluck('secondaryClass')->filter(fn ($c) => $c && $c->is_active && \App\Support\ClassSessions::meetsOn($c, $day))->values();
    }

    /** Undo markAttendance(): remove the On leave marks this leave made. Days another leave also covers stay marked. */
    public function unmarkAttendance(): void
    {
        $models = array_filter([$this->coversOneToOne() ? ClassAttendance::class : null, $this->coversDaycare() ? DaycareAttendance::class : null]);
        foreach ($models as $model) {
            $model::allBranches()->where('student_id', $this->student_id)->where('status', 'leave')
                ->where('marked_by', $this->applied_by)
                ->whereDate('date', '>=', $this->start_date)->whereDate('date', '<=', $this->end_date)->delete();
        }
        $others = self::allBranches()->where('student_id', $this->student_id)->whereKeyNot($this->id)
            ->whereDate('start_date', '<=', $this->end_date)->whereDate('end_date', '>=', $this->start_date)->get();
        $others->each(fn ($l) => $l->markAttendance($this->start_date, $this->end_date));
    }

    /**
     * The leave is cancelled (after unmarkAttendance()): its lessons take place, so their coming make-ups and the
     * deductions not on a paid bill yet are taken away. Already taught or deducted ones stay for the admin.
     *
     * @return array{cancelled: int, kept: int, teachers: \Illuminate\Support\Collection} teachers: ids, of the make-ups taken away
     */
    public function cancelMakeups(): array
    {
        $out = ['cancelled' => 0, 'kept' => 0, 'teachers' => collect()];
        if (! $this->coversOneToOne()) {
            return $out;
        }
        $of = fn ($q) => $q->allBranches()->where('student_id', $this->student_id)->where('reason', 'student_leave')
            ->whereDate('missed_date', '>=', $this->start_date)->whereDate('missed_date', '<=', $this->end_date)->get();
        $rows = $of(MakeupLesson::query())->concat(SecondaryMakeup::ready() ? $of(SecondaryMakeup::query()) : []);
        $paid = \App\Support\FeeBreakdown::paidBills($this->student_id);
        $refresh = false;
        foreach ($rows as $row) {
            [$type, $class] = $row instanceof MakeupLesson ? [OneToOneClass::class, $row->one_to_one_class_id] : [SecondaryClass::class, $row->secondary_class_id];
            // Still away that day (another leave, or marked by the teacher).
            if (ClassAttendance::allBranches()->where('attendable_type', $type)->where('attendable_id', $class)->where('student_id', $this->student_id)
                ->whereDate('date', $row->missed_date)->whereIn('status', ['leave', 'absent', 'cancelled'])->exists()) {
                continue;
            }
            if ($row->plan === 'none' ? $paid->has($row->apply_month)
                : ($row->status === 'done' || ($row->status === 'scheduled' && \App\Support\ClassSessions::begun($row->makeup_date, $row->start_time)))) {
                $out['kept']++;

                continue;
            }
            if ($row->plan) {   // still waiting: nothing was arranged
                $out['cancelled']++;
                $out['teachers']->push($row->teacher_id);
                $refresh = $refresh || $row->plan === 'none';
            }
            $row->delete();
        }
        if ($refresh) {
            \App\Support\BillRefresh::student(Student::allBranches()->findOrFail($this->student_id));
        }
        $out['teachers'] = $out['teachers']->filter()->unique()->values();

        return $out;
    }
}
