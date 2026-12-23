<?php

namespace App\Support;

use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * One student's week: their 1-to-1 classes and make-up / cover lessons coming up in the next 7 days.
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

        // Secondary (group) classes the student is in that week.
        if (\App\Models\SecondaryClass::ready()) {
            $enrolments = \App\Models\SecondaryEnrolment::allBranches()->with('secondaryClass.teacher')->where('student_id', $student->id)->get();
            foreach ($enrolments as $e) {
                $c = $e->secondaryClass;
                $date = $monday->copy()->addDays($c ? $c->day - 1 : 0);
                if (! $c || ! $c->is_active || $e->start_date->gt($date) || ($e->end_date && $e->end_date->lt($date)) || ! ClassSessions::meetsOn($c, $date)) {
                    continue;
                }
                $slots->push(['day' => $c->day, 'start' => substr($c->start_time, 0, 5), 'time' => substr($c->start_time, 0, 5).'–'.substr($c->end_time, 0, 5),
                    'title' => $c->subject.' ('.__('Secondary').')', 'teacher' => $c->teacher?->name, 'kind' => 'class']);
            }
        }

        $days = collect([1, 2, 3, 4, 5])->merge($slots->pluck('day')->filter(fn ($d) => $d > 5))->unique()->sort()->values();

        return $days->mapWithKeys(fn ($d) => [$d => $slots->where('day', $d)->sortBy('start')->values()]);
    }
}
