<?php

namespace App\Support;

use App\Models\ClassAttendance;
use App\Models\OneToOneClass;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Class sessions: each date a 1-to-1 or secondary class meets, worked out from its weekly day.
 * A session is ['date' => Carbon, 'class' => OneToOneClass|SecondaryClass].
 */
class ClassSessions
{
    /** URL type name => model class. */
    public const TYPES = ['one-to-one' => OneToOneClass::class, 'secondary' => \App\Models\SecondaryClass::class];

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

    /** The weekday (ISO) the class met on that date: its old day before a change of day (ClassScheduleChange). */
    public static function dayOn(\Illuminate\Database\Eloquent\Model $class, CarbonInterface $date): int
    {
        $change = \App\Models\ClassScheduleChange::of($class)->first(fn ($c) => $c->effective_date->gt($date));

        return $change ? (int) $change->old_day : (int) $class->day;
    }

    /** True when the class has a session on that date. */
    public static function meetsOn(\Illuminate\Database\Eloquent\Model $class, CarbonInterface $date): bool
    {
        if ($date->dayOfWeekIso !== self::dayOn($class, $date)) {
            return false;
        }

        return (! $class->start_date || $class->start_date->lte($date)) && (! $class->end_date || $class->end_date->gte($date));
    }

    /**
     * Students expected at a session: the 1-to-1 student, or those in the secondary class that day
     * plus students joining it for a make-up (each has makeup_guest set). On a whole-class make-up day:
     * the students of the missed lesson.
     */
    public static function students(\Illuminate\Database\Eloquent\Model $class, CarbonInterface $date): Collection
    {
        if ($class instanceof \App\Models\SecondaryClass) {
            if (! self::meetsOn($class, $date) && $m = \App\Models\SecondaryMakeup::classMakeupOn($class, $date)) {
                return $class->studentsOn($m->missed_date);
            }

            return $class->studentsOn($date)->concat(\App\Models\SecondaryMakeup::guestsOn($class, $date)->each(fn ($s) => $s->makeup_guest = true))
                ->unique('id')->sortBy('name')->values();
        }

        return collect([$class->student])->filter();
    }

    /**
     * A teacher's sessions from $days days ago up to today, newest first, each with
     * 'marked' (attendance rows) added. Used for the "Attendance" card.
     */
    public static function recentFor(int $teacherId, int $days = 7): Collection
    {
        $classes = OneToOneClass::with('student')->where('is_active', true)->where('teacher_id', $teacherId)->get()
            ->concat(\App\Models\SecondaryClass::ready() ? \App\Models\SecondaryClass::where('is_active', true)->where('teacher_id', $teacherId)->get() : []);
        // Days the teacher was on approved leave are left out (the cover / make-up teacher marks those).
        $leave = \App\Models\LeaveApplication::allBranches()->where('user_id', $teacherId)->where('status', 'approved')
            ->whereDate('end_date', '>=', today()->subDays($days))->whereDate('start_date', '<=', today())->get();
        $sessions = self::between($classes, today()->subDays($days), today())
            ->reject(fn ($s) => $leave->contains(fn ($l) => $s['date']->between($l->start_date, $l->end_date)))->values();
        // Secondary: lessons moved / covered, and the make-up and cover lessons this teacher teaches.
        $sessions = \App\Models\SecondaryMakeup::adjust($sessions, $teacherId, today()->subDays($days), today());
        $marks = self::marks($sessions);

        return $sessions->map(fn ($s) => $s + ['marked' => $marks->get(self::key(get_class($s['class']), $s['class']->id, $s['date']), collect())])
            ->reverse()->values();
    }

    public static function typeOf(\Illuminate\Database\Eloquent\Model $class): string
    {
        return $class instanceof \App\Models\SecondaryClass ? 'secondary' : 'one-to-one';
    }

    /** Short name for lists: "Subject (1-to-1, Student)". */
    public static function title(\Illuminate\Database\Eloquent\Model $class): string
    {
        if ($class instanceof \App\Models\SecondaryClass) {
            return __(':subject (Secondary, :level)', ['subject' => $class->subject, 'level' => $class->levelName()]);
        }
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
