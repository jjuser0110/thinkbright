<?php

namespace App\Support;

use App\Models\ClassAttendance;
use App\Models\OneToOneClass;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Class sessions: each date a 1-to-1 class meets, worked out from its weekly day.
 * A session is ['date' => Carbon, 'class' => OneToOneClass].
 */
class ClassSessions
{
    /** URL type name => model class. */
    public const TYPES = ['one-to-one' => OneToOneClass::class];

    /** Sessions of the given classes from $from to $to (both days included), sorted by date and time. */
    public static function between(iterable $classes, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $sessions = collect();
        for ($date = Carbon::parse($from)->startOfDay(); $date->lte($to); $date->addDay()) {
            foreach ($classes as $class) {
                if (self::meetsOn($class, $date)) {
                    $sessions->push(['date' => $date->copy(), 'class' => $class]);
                }
            }
        }

        return $sessions->sortBy(fn ($s) => $s['date']->format('Y-m-d').' '.$s['class']->start_time)->values();
    }

    /** True when the class has a session on that date. */
    public static function meetsOn(OneToOneClass $class, CarbonInterface $date): bool
    {
        if (! in_array($date->dayOfWeekIso, ClassClash::daysOf($class), true)) {
            return false;
        }

        return (! $class->start_date || $class->start_date->lte($date)) && (! $class->end_date || $class->end_date->gte($date));
    }

    /** Students expected at a session: the 1-to-1 student. */
    public static function students(OneToOneClass $class, CarbonInterface $date): Collection
    {
        return collect([$class->student])->filter();
    }

    /**
     * A teacher's sessions from $days days ago up to today, newest first, each with
     * 'marked' (attendance rows) added. Used for the "Attendance" card.
     */
    public static function recentFor(int $teacherId, int $days = 7): Collection
    {
        $classes = OneToOneClass::with('student')->where('is_active', true)->where('teacher_id', $teacherId)->get();
        // Days the teacher was on approved leave are left out (the cover / make-up teacher marks those).
        $leave = \App\Models\LeaveApplication::allBranches()->where('user_id', $teacherId)->where('status', 'approved')
            ->whereDate('end_date', '>=', today()->subDays($days))->whereDate('start_date', '<=', today())->get();
        $sessions = self::between($classes, today()->subDays($days), today())
            ->reject(fn ($s) => $leave->contains(fn ($l) => $s['date']->between($l->start_date, $l->end_date)))->values();
        $marks = self::marks($sessions);

        return $sessions->map(fn ($s) => $s + ['marked' => $marks->get(self::key(get_class($s['class']), $s['class']->id, $s['date']), collect())])
            ->reverse()->values();
    }

    public static function typeOf(OneToOneClass $class): string
    {
        return 'one-to-one';
    }

    /** Short name for lists: "Subject (1-to-1, Student)". */
    public static function title(OneToOneClass $class): string
    {
        return __(':subject (1-to-1, :student)', ['subject' => $class->subject, 'student' => $class->student?->name]);
    }

    /**
     * Attendance already marked for these sessions, keyed "type:id:Y-m-d" => collection of rows.
     */
    public static function marks(Collection $sessions): Collection
    {
        if ($sessions->isEmpty()) {
            return collect();
        }
        $dates = $sessions->map(fn ($s) => $s['date']);

        return ClassAttendance::query()
            ->whereBetween('date', [$dates->min()->toDateString(), $dates->max()->toDateString()])
            ->where(function ($q) use ($sessions) {
                foreach ($sessions->groupBy(fn ($s) => get_class($s['class'])) as $type => $items) {
                    $q->orWhere(fn ($w) => $w->where('attendable_type', $type)->whereIn('attendable_id', $items->map(fn ($s) => $s['class']->id)->unique()));
                }
            })
            ->get()
            ->groupBy(fn ($a) => self::key($a->attendable_type, $a->attendable_id, $a->date));
    }

    public static function key(string $modelClass, int $id, CarbonInterface $date): string
    {
        return array_search($modelClass, self::TYPES, true).':'.$id.':'.$date->format('Y-m-d');
    }
}
