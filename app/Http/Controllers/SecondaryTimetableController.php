<?php

namespace App\Http\Controllers;

use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\User;
use Illuminate\Http\Request;

/** Weekly grid of secondary classes with their seats. Admins see every teacher; a teacher their own classes. */
class SecondaryTimetableController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(SecondaryClass::ready(), 404);
        $user = $request->user();
        $teacherId = $user->isAdmin() ? ($request->integer('teacher_id') ?: null) : $user->id;
        $monday = \App\Support\WeekTimetable::monday($request->query('week'));
        $sunday = $monday->copy()->addDays(6);

        $classes = SecondaryClass::with('teacher')->where('is_active', true)
            ->whereDate('start_date', '<=', $sunday)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $monday))
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->orderBy('start_time')->get()
            ->each(fn ($c) => $c->seats = $c->taken(today()->max($monday)));

        $week = [];
        foreach (OneToOneClass::DAYS as $day => $name) {
            $date = $monday->copy()->addDays($day - 1);
            $slots = $classes->filter(fn ($c) => $c->day === $day && $c->start_date->lte($date) && (! $c->end_date || $c->end_date->gte($date)))->values();
            if ($day <= 5 || $slots->isNotEmpty()) {
                $week[$day] = $slots;
            }
        }

        // Lessons this calendar month (each class: every one of its weekday between its start and end date).
        $first = today()->startOfMonth();
        $last = today()->endOfMonth();
        $thisMonth = 0;
        foreach (SecondaryClass::where('is_active', true)->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))->get() as $class) {
            $from = $class->start_date->gt($first) ? $class->start_date->copy() : $first->copy();
            $to = $class->end_date && $class->end_date->lt($last) ? $class->end_date->copy() : $last->copy();
            for ($d = $from; $d->lte($to); $d->addDay()) {
                $thisMonth += $d->dayOfWeekIso === \App\Support\ClassSessions::dayOn($class, $d) ? 1 : 0;
            }
        }

        return view('secondary.timetable', [
            'weekLessons' => collect($week)->sum(fn ($s) => $s->count()),
            'thisMonth' => $thisMonth,
            'monthName' => today()->format('F Y'),
            'students' => $classes->sum('seats'),
            'week' => $week,
            'weekStart' => $monday,
            'count' => $classes->count(),
            'full' => $classes->filter(fn ($c) => $c->seats >= $c->capacity)->count(),
            'teachers' => $user->isAdmin() ? User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']) : collect(),
            'teacherId' => $teacherId,
        ]);
    }
}
