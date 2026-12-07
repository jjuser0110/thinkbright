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
