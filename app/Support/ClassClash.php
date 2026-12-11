<?php

namespace App\Support;

use App\Models\DaycareTimetable;
use App\Models\OneToOneClass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Finds weekly time clashes between 1-to-1 classes (and a teacher's daycare duty), for a
 * teacher or a student. Only classes that are active and not ended are counted, in every branch.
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
        // The teacher's daycare duties (Daycare Timetable) count too.
        $daycare = DaycareTimetable::allBranches()->where('teacher_id', $teacherId)->get();

        return self::clashes($oneToOne->concat($daycare), $days, $start, $end, $ignore);
    }

    /** Classes the student already attends at an overlapping time. */
    public static function forStudent(?int $studentId, array $days, string $start, string $end, ?Model $ignore = null): array
    {
        if (! $studentId) {
            return [];
        }
        $oneToOne = OneToOneClass::allBranches()->with('student')->where('student_id', $studentId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->get();

        return self::clashes($oneToOne, $days, $start, $end, $ignore);
    }

    /**
     * Lessons on one date that overlap the given time: weekly 1-to-1 classes running that day,
     * the teacher's daycare duty, and other scheduled make-up / cover lessons that day.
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
            if ($column === 'teacher_id') {
                $daycare = DaycareTimetable::allBranches()->where('teacher_id', $id)->where('day', $day->dayOfWeekIso)->get();
                foreach ($daycare->filter(fn ($d) => $overlaps($d->start_time, $d->end_time)) as $d) {
                    $lines[] = __('Daycare: :activity (:when)', ['activity' => $d->activity, 'when' => $day->format('D d M').' '.$d->timeRange()]);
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
    public static function daysOf(OneToOneClass|DaycareTimetable $class): array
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
            $when = collect($sameDays)->map(fn ($d) => __(OneToOneClass::DAYS[$d]))->implode(', ').' '.$class->timeRange();
            $lines[] = match (true) {
                $class instanceof DaycareTimetable => __('Daycare: :activity (:when)', ['activity' => $class->activity, 'when' => $when]),
                default => __('1-to-1 :subject with :student (:when)', ['subject' => $class->subject, 'student' => $class->student?->name, 'when' => $when]),
            };
        }

        return $lines;
    }
}
