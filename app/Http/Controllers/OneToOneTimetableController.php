<?php

namespace App\Http\Controllers;

use App\Models\OneToOneClass;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Weekly grid of 1-to-1 classes, read-only and printable. Admins see every teacher
 * (or one, with the filter); a teacher sees only their own classes.
 */
class OneToOneTimetableController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $teacherId = $user->isAdmin() ? ($request->integer('teacher_id') ?: null) : $user->id;

        // Classes that are running now or have not started yet.
        $classes = OneToOneClass::with(['student', 'teacher'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->orderBy('start_time')
            ->get();

        // The grid shows one real week (this week unless another is picked), always up to date:
        // make-ups, cover teachers and leave included; clashes flagged.
        $monday = \App\Support\WeekTimetable::monday($request->query('week'));
        $rows = \App\Support\WeekTimetable::rows($monday, null)
            ->when($teacherId, fn ($r) => $r->where('teacher_id', $teacherId))
            // This branch's classes, also those ended since (an earlier week shows them).
            ->when(! $teacherId, fn ($r) => $r->whereIn('class_id', OneToOneClass::where('is_active', true)->pluck('id')))->values();
        $clashes = \App\Support\WeekTimetable::clashes($rows);
        $rows = $rows->map(fn ($r) => $r + ['clash' => isset($clashes[\App\Support\WeekTimetable::key($r)])]);
        $week = [];
        foreach (OneToOneClass::DAYS as $day => $name) {
            $slots = $rows->filter(fn ($r) => \Carbon\Carbon::parse($r['date'])->dayOfWeekIso === $day)->values();
            // Saturday and Sunday only show when something is on.
            if ($day <= 5 || $slots->isNotEmpty()) {
                $week[$day] = $slots;
            }
        }

        // How many lessons in this calendar month: each class counts every one of its weekday
        // that falls between its start and end date.
        $first = today()->startOfMonth();
        $last = today()->endOfMonth();
        $thisMonth = 0;
        foreach ($classes as $class) {
            $from = $class->start_date && $class->start_date->gt($first) ? $class->start_date->copy() : $first->copy();
            $to = $class->end_date && $class->end_date->lt($last) ? $class->end_date->copy() : $last->copy();
            for ($d = $from; $d->lte($to); $d->addDay()) {
                if ($d->dayOfWeekIso === (int) $class->day) {
                    $thisMonth++;
                }
            }
        }

        return view('one_to_one.timetable', [
            'week' => $week,
            'thisMonth' => $thisMonth,
            'monthName' => today()->format('F Y'),
            'count' => $classes->count(),
            'teachers' => $user->isAdmin()
                ? User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'teacherId' => $teacherId,
            'weekStart' => $monday,
            'weekLessons' => $rows->whereNotIn('kind', ['leave', 'cancelled'])->count(),
            'clashCount' => count($clashes),
            'students' => $classes->pluck('student_id')->unique()->count(),
        ]);
    }
}
