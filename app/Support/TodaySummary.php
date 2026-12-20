<?php

namespace App\Support;

use App\Models\DaycareAttendance;
use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\Student;
use App\Models\StudentLeave;

/**
 * Today's head counts for the admin dashboard (no money): students and
 * teachers on leave. Daycare, lunch, tea break, bath and transport have their own cards.
 * Each row: [icon, label, value, link or null].
 */
class TodaySummary
{
    public static function make(): array
    {
        $today = now()->toDateString();
        $onLeave = StudentLeave::whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->pluck('student_id')->unique();
        $teachersOnLeave = LeaveApplication::where('status', 'approved')->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->count();

        $rows = [];
        $rows[] = ['fa-user-clock', __('Students on leave'), $onLeave->count(), null];
        $rows[] = ['fa-person-walking-luggage', __('Teachers on leave'), $teachersOnLeave, route('leave.index')];

        return $rows;
    }

    /**
     * How many students and teachers have a 1-to-1 lesson today (each person once): the weekly
     * lessons not missed, plus make-up and cover lessons set for today.
     */
    public static function oneToOne($classes): array
    {
        $today = now()->startOfDay();
        $missed = MakeupLesson::whereDate('missed_date', $today->toDateString())->pluck('one_to_one_class_id');

        $lessons = $classes->filter(fn ($c) => in_array($today->dayOfWeekIso, ClassClash::daysOf($c), true)
                && (! $c->start_date || $c->start_date->lte($today)) && (! $c->end_date || $c->end_date->gte($today))
                && ! $missed->contains($c->id))->toBase()
            ->concat(MakeupLesson::whereDate('makeup_date', $today->toDateString())->whereIn('status', ['scheduled', 'done'])->get());

        return ['students' => $lessons->pluck('student_id')->filter()->unique()->count(), 'teachers' => $lessons->pluck('teacher_id')->filter()->unique()->count()];
    }

    /**
     * Daycare today, as students: expected (everyone not on leave), and of those present, absent and
     * left (no mark yet); leave = on leave, from a leave record or marked so. All empty on weekends.
     */
    public static function daycare(): array
    {
        $d = now()->toDateString();
        $kids = now()->isWeekday() ? Student::active()->where('daycare', true)->orderBy('name')->get() : collect();
        $marks = DaycareAttendance::whereDate('date', $d)->pluck('status', 'student_id');
        $away = StudentLeave::forDaycare()->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('student_id');
        // A mark wins over the leave record: the student came after all.
        $status = fn ($s) => $marks[$s->id] ?? ($away->contains($s->id) ? 'leave' : 'left');
        $by = $kids->groupBy($status);
        $of = fn ($key) => $by->get($key, collect());

        return [
            'expected' => $kids->reject(fn ($s) => $status($s) === 'leave')->values(),
            'present' => $of('present'), 'absent' => $of('absent'), 'left' => $of('left'), 'leave' => $of('leave'),
        ];
    }
}
