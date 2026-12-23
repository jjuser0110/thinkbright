<?php

namespace App\Support;

use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Finds weekly time clashes between 1-to-1 and secondary classes, for a teacher or
 * a student. Only classes that are active and not ended are counted, in every branch.
 * Clashes are a warning: the admin can still save after ticking "Save anyway".
 */
class ClassClash
{
    /**
     * Classes the teacher already teaches at an overlapping time.
     *
     * @param  int[]  $days  ISO weekdays
     * @return string[]  one line per clash
     */
    public static function forTeacher(?int $teacherId, array $days, string $start, string $end, ?Model $ignore = null): array
    {
        if (! $teacherId) {
            return [];
        }
        $oneToOne = OneToOneClass::allBranches()->with('student')->where('teacher_id', $teacherId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->get();
        $secondary = SecondaryClass::ready() ? SecondaryClass::allBranches()->running()->where('teacher_id', $teacherId)->get() : collect();

        return self::clashes($oneToOne->concat($secondary), $days, $start, $end, $ignore);
    }

    /** Classes the student already attends at an overlapping time. */
    public static function forStudent(?int $studentId, array $days, string $start, string $end, ?Model $ignore = null): array
    {
        if (! $studentId) {
            return [];
        }
        $oneToOne = OneToOneClass::allBranches()->with('student')->where('student_id', $studentId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->get();
        // Secondary classes the student is in now or will join (a place ending today is free again).
        $secondary = SecondaryClass::ready() ? SecondaryEnrolment::allBranches()->with('secondaryClass')->where('student_id', $studentId)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', today()))->get()
            ->pluck('secondaryClass')->filter(fn ($c) => $c && $c->is_active && (! $c->end_date || $c->end_date->gte(today())))->unique('id') : collect();

        return self::clashes($oneToOne->concat($secondary), $days, $start, $end, $ignore);
    }

    /**
     * Lessons on one date that overlap the given time: weekly 1-to-1 and secondary classes running that day
     * and other scheduled make-up / cover lessons that day.
     *
     * @return string[]  one line per clash
     */
    public static function onDate(?int $teacherId, ?int $studentId, string $date, string $start, string $end, ?int $ignoreClassId = null, ?int $ignoreMakeupId = null): array
    {
        $day = \Carbon\Carbon::parse($date);
        $start = substr($start, 0, 5);
        $end = substr($end, 0, 5);
        $overlaps = fn ($s, $e) => substr($s, 0, 5) < $end && $start < substr($e, 0, 5);
        $lines = [];

        foreach (['teacher_id' => $teacherId, 'student_id' => $studentId] as $column => $id) {
            if (! $id) {
                continue;
            }
            $weekly = OneToOneClass::allBranches()->with('student')->where($column, $id)->currentlyActive($day)
                ->where('day', $day->dayOfWeekIso)->when($ignoreClassId, fn ($q) => $q->whereKeyNot($ignoreClassId))->get();
            foreach ($weekly->filter(fn ($c) => $overlaps($c->start_time, $c->end_time)) as $c) {
                $lines[] = __('1-to-1 :subject with :student (:when)', ['subject' => $c->subject, 'student' => $c->student?->name, 'when' => $day->format('D d M').' '.$c->timeRange()]);
            }
            $makeups = \App\Models\MakeupLesson::with(['oneToOneClass', 'student'])->where('status', 'scheduled')->whereDate('makeup_date', $day)
                ->where($column, $id)->when($ignoreMakeupId, fn ($q) => $q->whereKeyNot($ignoreMakeupId))->get();
            foreach ($makeups->filter(fn ($m) => $m->start_time && $overlaps($m->start_time, $m->end_time)) as $m) {
                $lines[] = __('Make-up :subject with :student (:when)', ['subject' => $m->oneToOneClass?->subject, 'student' => $m->student?->name, 'when' => $day->format('D d M').' '.$m->timeRange()]);
            }
            if (SecondaryClass::ready()) {
                $secondary = $column === 'teacher_id'
                    ? SecondaryClass::allBranches()->running($day)->where('teacher_id', $id)->where('day', $day->dayOfWeekIso)->whereDate('start_date', '<=', $day)->get()
                    : SecondaryEnrolment::allBranches()->with('secondaryClass')->where('student_id', $id)->whereDate('start_date', '<=', $day)
                        ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $day))->get()->pluck('secondaryClass')
                        ->filter(fn ($c) => $c && $c->is_active && $c->day === $day->dayOfWeekIso && (! $c->end_date || $c->end_date->gte($day)));
                foreach ($secondary->filter(fn ($c) => $overlaps($c->start_time, $c->end_time)) as $c) {
                    $lines[] = __('Secondary :class', ['class' => $c->label()]);
                }
            }
            if (\App\Models\SecondaryMakeup::ready()) {
                // Secondary make-ups that day: a cover / whole-class make-up the teacher teaches, a class a student joins,
                // or the whole-class make-up of a class the student is in.
                $rows = \App\Models\SecondaryMakeup::allBranches()->with('secondaryClass')->where('status', 'scheduled')->whereDate('makeup_date', $day)
                    ->when($column === 'teacher_id', fn ($q) => $q->where('teacher_id', $id)->whereIn('plan', ['cover', 'makeup']))
                    ->when($column === 'student_id', fn ($q) => $q->where(fn ($w) => $w->where(fn ($x) => $x->where('plan', 'join')->where('student_id', $id))
                        ->orWhere(fn ($x) => $x->where('plan', 'makeup')->whereNull('student_id')
                            ->whereIn('secondary_class_id', SecondaryEnrolment::allBranches()->where('student_id', $id)->pluck('secondary_class_id')))))
                    ->get();
                foreach ($rows->filter(fn ($m) => $m->start_time && $overlaps($m->start_time, $m->end_time)) as $m) {
                    $lines[] = __('Secondary make-up :class (:when)', ['class' => $m->secondaryClass?->label(), 'when' => $day->format('D d M').' '.$m->timeRange()]);
                }
            }
        }

        return array_values(array_unique($lines));
    }

    /**
     * Stop the save with the clashes listed, unless the admin ticked "Save anyway".
     * The messages go to the "clash" error bag (see the class_clash partial).
     */
    public static function stopUnlessConfirmed(Request $request, array $clashes): void
    {
        if ($clashes && ! $request->boolean('confirm_clash')) {
            throw ValidationException::withMessages(['clash' => array_values(array_unique($clashes))])->errorBag('clash');
        }
    }

    /** Weekdays a class runs on. */
    public static function daysOf(Model $class): array
    {
        return [(int) $class->day];
    }

    private static function clashes($classes, array $days, string $start, string $end, ?Model $ignore): array
    {
        $start = substr($start, 0, 5);
        $end = substr($end, 0, 5);
        $days = array_map('intval', $days);
        $lines = [];

        foreach ($classes as $class) {
            if ($ignore && $class instanceof $ignore && $class->getKey() === $ignore->getKey()) {
                continue;
            }
            $sameDays = array_intersect($days, self::daysOf($class));
            $overlap = substr($class->start_time, 0, 5) < $end && $start < substr($class->end_time, 0, 5);
            if (! $sameDays || ! $overlap) {
                continue;
            }
            if ($class instanceof SecondaryClass) {
                $lines[] = __('Secondary :class', ['class' => $class->label()]);

                continue;
            }
            $when = collect($sameDays)->map(fn ($d) => __(OneToOneClass::DAYS[$d]))->implode(', ').' '.$class->timeRange();
            $lines[] = __('1-to-1 :subject with :student (:when)', ['subject' => $class->subject, 'student' => $class->student?->name, 'when' => $when]);
        }

        return $lines;
    }
}
