<?php

namespace App\Support;

use App\Models\DaycareTimetable;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * One student's week: their 1-to-1 classes, the daycare activities (for daycare students),
 * and make-up / cover lessons coming up in the next 7 days.
 */
class StudentTimetable
{
    /** @return Collection<int, Collection>  ISO day (1-7) => slots sorted by time; Sat / Sun only when used */
    public static function week(Student $student): Collection
    {
        $slots = collect();

        foreach (OneToOneClass::allBranches()->with('teacher')->where('student_id', $student->id)->currentlyActive()->get() as $c) {
            $slots->push(['day' => (int) $c->day, 'start' => $c->start_time, 'time' => $c->timeRange(),
                'title' => $c->subject.' (1-to-1)', 'teacher' => $c->teacher?->name, 'kind' => 'class']);
        }

        if ($student->daycare) {
            foreach (DaycareTimetable::allBranches()->with('teacher')->where('branch_id', $student->branch_id)->get() as $d) {
                $slots->push(['day' => (int) $d->day, 'start' => $d->start_time, 'time' => $d->timeRange(),
                    'title' => $d->activity, 'teacher' => $d->teacher?->name, 'kind' => 'daycare']);
            }
        }

        $makeups = MakeupLesson::allBranches()->with(['teacher', 'oneToOneClass'])->where('student_id', $student->id)->where('status', 'scheduled')
            ->whereBetween('makeup_date', [now()->toDateString(), now()->addDays(6)->toDateString()])->get();
        foreach ($makeups as $m) {
            $slots->push(['day' => $m->makeup_date->dayOfWeekIso, 'start' => $m->start_time, 'time' => $m->timeRange(),
                'title' => ($m->plan === 'cover' ? __('Cover') : __('Make-up')).': '.$m->oneToOneClass?->subject.' · '.$m->makeup_date->format('d M'),
                'teacher' => $m->teacher?->name, 'kind' => 'makeup']);
        }

        $days = collect([1, 2, 3, 4, 5])->merge($slots->pluck('day')->filter(fn ($d) => $d > 5))->unique()->sort()->values();

        return $days->mapWithKeys(fn ($d) => [$d => $slots->where('day', $d)->sortBy('start')->values()]);
    }
}
