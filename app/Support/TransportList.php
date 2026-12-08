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
 * The pickup list for one day: every assignment that applies, with that day's adjustment,
 * minus students on leave. Each row: assignment, student, school, area, period, time,
 * person (driver / teacher name), person_key, cancelled, on_leave, note.
 */
class TransportList
{
    public static function forDate(Carbon $date): Collection
    {
        $d = $date->toDateString();
        $assignments = TransportAssignment::with(['student', 'school', 'driver', 'teacher'])->get()
            ->filter(fn ($a) => $a->student && $a->student->is_active && $a->appliesOn($date));
        $adjust = TransportAdjustment::whereIn('transport_assignment_id', $assignments->pluck('id'))->whereDate('date', $d)->get()->keyBy('transport_assignment_id');
        $onLeave = StudentLeave::whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('student_id');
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
                'period' => $a->period,
                'time' => $adj?->pickup_time ? substr($adj->pickup_time, 0, 5) : $a->time(),
                'person' => $person ?? __('Not assigned'),
                'person_key' => $driverId ? 'd'.$driverId : ($teacherId ? 't'.$teacherId : 'none'),
                'is_teacher' => ! $driverId && (bool) $teacherId,
                'cancelled' => (bool) $adj?->cancelled,
                'on_leave' => $onLeave->contains($a->student_id),
                'note' => $adj?->note ?? $a->note,
            ];
        })->sortBy(fn ($r) => $r['period'].' '.$r['time'].' '.$r['student'])->values();
    }

    /** Rows that really need a pickup (not cancelled, student not on leave). */
    public static function active(Carbon $date): Collection
    {
        return self::forDate($date)->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->values();
    }
}
