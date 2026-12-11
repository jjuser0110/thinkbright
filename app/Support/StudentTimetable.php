<?php

namespace App\Support;

use App\Models\DaycareTimetable;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * One student's week: their 1-to-1 classes, the daycare activities (for daycare students),
 * and make-up / cover lessons coming up in the next 7 days.
 */
class StudentTimetable
{
    /** @return Collection<int, Collection>  ISO day (1-7) => slots sorted by time; Sat / Sun only when used */
    public static function week(Student $student, ?\Carbon\CarbonInterface $monday = null): Collection
    {
        // 1-to-1 lessons of one real week (this week by default): make-ups, cover teachers and leave included.
        $monday ??= WeekTimetable::monday();
        $slots = collect();
        foreach (WeekTimetable::rows($monday, null)->where('student_id', $student->id) as $r) {
            $label = ['cover' => __('Cover'), 'makeup' => __('Make-up'), 'leave' => __('On leave')][$r['kind']] ?? null;
            $slots->push(['day' => \Carbon\Carbon::parse($r['date'])->dayOfWeekIso, 'start' => $r['start'], 'time' => $r['start'].'–'.$r['end'],
                'title' => ($label ? $label.': ' : '').$r['subject'].' (1-to-1)', 'teacher' => $r['teacher'], 'kind' => $r['kind'] === 'lesson' ? 'class' : ($r['kind'] === 'leave' ? 'class' : 'makeup')]);
        }
        if ($student->daycare) {
            foreach (DaycareTimetable::allBranches()->with('teacher')->where('branch_id', $student->branch_id)->get() as $d) {
                $slots->push(['day' => (int) $d->day, 'start' => $d->start_time, 'time' => $d->timeRange(),
                    'title' => $d->activity, 'teacher' => $d->teacher?->name, 'kind' => 'daycare']);
            }
        }

        $days = collect([1, 2, 3, 4, 5])->merge($slots->pluck('day')->filter(fn ($d) => $d > 5))->unique()->sort()->values();

        return $days->mapWithKeys(fn ($d) => [$d => $slots->where('day', $d)->sortBy('start')->values()]);
    }
}
