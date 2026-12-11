<?php

namespace App\Support;

use App\Models\DaycareAttendance;
use App\Models\LeaveApplication;
use App\Models\Student;
use App\Models\StudentLeave;

/**
 * Today's head counts for the admin dashboard (no money): students expected / marked present,
 * students and teachers on leave.
 * Each row: [icon, label, value, link or null].
 */
class TodaySummary
{
    public static function make(): array
    {
        $today = now()->toDateString();
        $onLeave = StudentLeave::whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->pluck('student_id')->unique();
        $daycareLeave = StudentLeave::forDaycare()->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->pluck('student_id')->unique();
        $daycare = Student::active()->where('daycare', true)->pluck('id');
        $present = DaycareAttendance::whereDate('date', $today)->where('status', 'present')->count();
        $teachersOnLeave = LeaveApplication::where('status', 'approved')->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->count();

        $rows = [];
        if (now()->isWeekday()) {
            $rows[] = ['fa-child-reaching', __('Daycare students expected'), $daycare->diff($daycareLeave)->count(), route('daycare_attendance.index')];
            $rows[] = ['fa-clipboard-check', __('Marked present'), $present, route('daycare_attendance.index')];
        }
        $rows[] = ['fa-user-clock', __('Students on leave'), $onLeave->count(), null];
        $rows[] = ['fa-person-walking-luggage', __('Teachers on leave'), $teachersOnLeave, route('leave.index')];
        $rows[] = ['fa-van-shuttle', __('Students to pick up'), TransportList::active(now()->startOfDay())->count(), route('transport.driver')];
        $rows[] = ['fa-utensils', __('Lunch sets'), LunchList::count(now()->startOfDay()), route('lunch.index')];

        return $rows;
    }
}
