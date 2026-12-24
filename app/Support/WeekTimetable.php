<?php

namespace App\Support;

use App\Models\ClassAttendance;
use App\Models\ClassTermChange;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\StudentLeave;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The dated 1-to-1 timetable of one week (Monday to Sunday) for a branch, as plain rows that can
 * be stored when the week is published: class lessons (with any cover teacher), scheduled
 * make-up lessons, and a note when the student is on leave or the lesson is cancelled.
 */
class WeekTimetable
{
    public static function monday(mixed $date = null): Carbon
    {
        return self::day($date)->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /** The day in a page's address (?date= or ?week=); empty or not a date: today. */
    public static function day(mixed $date = null): Carbon
    {
        try {
            return ($date && is_string($date) ? Carbon::parse($date) : today())->startOfDay();
        } catch (\Carbon\Exceptions\InvalidFormatException) {
            return today();
        }
    }

    public static function rows(CarbonInterface $monday, ?int $branchId): Collection
    {
        $sunday = $monday->copy()->addDays(6);
        $classes = OneToOneClass::allBranches()->with(['student', 'teacher'])->where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get();

        $makeups = MakeupLesson::allBranches()->with(['oneToOneClass.student', 'teacher'])
            ->whereIn('one_to_one_class_id', $classes->pluck('id'))->get();
        $covers = $makeups->where('plan', 'cover')->keyBy(fn ($m) => $m->one_to_one_class_id.':'.$m->missed_date->toDateString());
        $moved = $makeups->where('plan', 'makeup')->map(fn ($m) => $m->one_to_one_class_id.':'.$m->missed_date->toDateString());
        // No make-up, or marked Cancelled (a student's own leave or absence is not a cancelled lesson).
        $cancelled = $makeups->where('plan', 'none')->whereIn('reason', ['teacher_leave', 'lesson_cancelled'])->toBase()
            ->map(fn ($m) => $m->one_to_one_class_id.':'.$m->missed_date->toDateString())
            ->concat(ClassAttendance::allBranches()->where('attendable_type', OneToOneClass::class)->where('status', 'cancelled')
                ->whereBetween('date', [$monday->toDateString(), $sunday->toDateString()])->get()->map(fn ($a) => $a->attendable_id.':'.$a->date->toDateString()));
        $leaves = StudentLeave::allBranches()->forOneToOne()->whereIn('student_id', $classes->pluck('student_id')->unique())
            ->whereDate('start_date', '<=', $sunday)->whereDate('end_date', '>=', $monday)->get();

        // The teacher of that day: a class given to another teacher since keeps the old one before the change.
        ClassTermChange::preload($classes);
        $names = User::allBranches()->get(['id', 'name'])->keyBy('id');
        $rows = collect();
        foreach (ClassSessions::between($classes, $monday, $sunday) as $s) {
            $class = $s['class'];
            $date = $s['date']->toDateString();
            $key = $class->id.':'.$date;
            if ($moved->contains($key)) continue;            // moved to a make-up day
            $cover = $covers->get($key);
            $onLeave = $leaves->contains(fn ($l) => $l->student_id === $class->student_id && $l->start_date->toDateString() <= $date && $l->end_date->toDateString() >= $date);
            $rows->push(self::row($class, $date, substr($class->start_time, 0, 5), substr($class->end_time, 0, 5),
                $cover?->teacher ?? $names->get(ClassTermChange::teacherOn($class, $s['date'])), $cover ? 'cover' : ($cancelled->contains($key) ? 'cancelled' : ($onLeave ? 'leave' : 'lesson'))));
        }
        foreach ($makeups->where('plan', 'makeup')->whereIn('status', ['scheduled', 'done']) as $m) {
            if ($m->makeup_date && $m->makeup_date->between($monday, $sunday) && $m->oneToOneClass) {
                $rows->push(self::row($m->oneToOneClass, $m->makeup_date->toDateString(), substr((string) $m->start_time, 0, 5), substr((string) $m->end_time, 0, 5), $m->teacher, 'makeup'));
            }
        }

        return $rows->sortBy(fn ($r) => $r['date'].' '.$r['start'])->values();
    }

    /** Keys (see key()) of lessons that overlap another lesson of the same teacher or student that day. */
    public static function clashes($rows): array
    {
        $rows = collect($rows)->reject(fn ($r) => in_array($r['kind'], ['leave', 'cancelled'], true))->values();
        $keys = [];
        foreach ($rows as $i => $a) {
            foreach ($rows->slice($i + 1) as $b) {
                $same = ($a['teacher_id'] && $a['teacher_id'] === $b['teacher_id']) || $a['student_id'] === $b['student_id'];
                if ($a['date'] === $b['date'] && $same && $a['start'] < $b['end'] && $b['start'] < $a['end']) {
                    $keys[self::key($a)] = $keys[self::key($b)] = true;
                }
            }
        }

        return $keys;
    }

    public static function key(array $row): string
    {
        return $row['class_id'].':'.$row['date'].':'.$row['start'];
    }

    private static function row(OneToOneClass $class, string $date, string $start, string $end, $teacher, string $kind): array
    {
        return ['date' => $date, 'start' => $start, 'end' => $end, 'class_id' => $class->id, 'subject' => $class->subject,
            'student_id' => $class->student_id, 'student' => $class->student?->name,
            'teacher_id' => $teacher?->id, 'teacher' => $teacher?->name, 'kind' => $kind];
    }
}
