<?php

namespace App\Support;

use App\Models\Driver;
use App\Models\StudentLeave;
use App\Models\TransportAdjustment;
use App\Models\TransportAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The pickup list for one day: one pickup per student (a one-week-only assignment wins over the
 * every-week one), with that day's change. Each row: assignment, adjustment, student, school, area,
 * time, usual_time, person, usual_person, person_key, is_teacher, cancelled, on_leave, note, reason.
 */
class TransportList
{
    public static function forDate(Carbon $date): Collection
    {
        $d = $date->toDateString();
        $assignments = TransportAssignment::with(['student', 'school', 'driver', 'teacher'])->get()
            ->filter(fn ($a) => $a->student && $a->student->is_active && $a->appliesOn($date))
            ->sortBy(fn ($a) => [$a->week_start ? 0 : 1, $a->period === 'pm' ? 0 : 1, -$a->id])
            ->unique('student_id');
        $adjust = TransportAdjustment::whereIn('transport_assignment_id', $assignments->pluck('id'))->whereDate('date', $d)->get()->keyBy('transport_assignment_id');
        $onLeave = StudentLeave::forDaycare()->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('student_id');
        $drivers = Driver::pluck('name', 'id');
        $teachers = User::allBranches()->whereIn('id', $adjust->pluck('teacher_id')->filter())->pluck('name', 'id');

        return $assignments->map(function ($a) use ($adjust, $onLeave, $drivers, $teachers) {
            $adj = $adjust->get($a->id);
            $driverId = $adj?->driver_id ?? ($adj?->teacher_id ? null : $a->driver_id);
            $teacherId = $adj?->teacher_id ?? ($adj?->driver_id ? null : $a->teacher_id);
            $person = $driverId ? $drivers->get($driverId) : ($teacherId ? ($teachers->get($teacherId) ?? $a->teacher?->name) : null);

            return [
                'assignment' => $a,
                'adjustment' => $adj,
                'student' => $a->student->name,
                'school' => $a->school?->name,
                'area' => $a->school?->address,
                'time' => $adj?->pickup_time ? substr($adj->pickup_time, 0, 5) : $a->time(),
                'usual_time' => $a->time(),
                'person' => $person ?? __('Not assigned'),
                'usual_person' => $a->personName() ?? __('Not assigned'),
                'person_key' => $driverId ? 'd'.$driverId : ($teacherId ? 't'.$teacherId : 'none'),
                'is_teacher' => ! $driverId && (bool) $teacherId,
                'cancelled' => (bool) $adj?->cancelled,
                'on_leave' => $onLeave->contains($a->student_id),
                'note' => $a->note,
                'reason' => $adj?->note,
            ];
        })->sortBy(fn ($r) => $r['time'].' '.$r['school'].' '.$r['student'])->values();
    }

    /** Rows of one day grouped by who drives, then trips (same time and school). */
    public static function trips(Collection $rows): Collection
    {
        return $rows->groupBy('person')->map(fn ($list) => $list->groupBy(fn ($r) => ($r['time'] ?? '—').'|'.($r['school'] ?? '—')));
    }

    /** Rows that really need a pickup (not cancelled, student not on leave). */
    public static function active(Carbon $date): Collection
    {
        return self::forDate($date)->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->values();
    }
}
