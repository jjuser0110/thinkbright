<?php

namespace App\Support;

use App\Http\Controllers\SecondaryClassController;
use App\Models\ActivityLog;
use App\Models\MakeupLesson;
use App\Models\SecondaryClass;
use App\Models\SecondaryMakeup;
use App\Models\Student;

/**
 * A student made Inactive stops their classes (history kept); made Active again, the admin is told what was
 * stopped so they can add it back (nothing is added back by itself).
 */
class StudentStatus
{
    /** Stop every running or coming 1-to-1 class and secondary place. Returns lines for the message. */
    public static function stopClasses(Student $student): array
    {
        $today = today();
        $lines = [];
        foreach ($student->oneToOneClasses()->with('teacher')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))->get() as $c) {
            // Not started yet: switched off. Running: ends today (today's lesson stays).
            $c->start_date && $c->start_date->gt($today) ? $c->update(['is_active' => false]) : $c->update(['end_date' => $today->toDateString()]);
            $lines[] = __('1-to-1').' '.$c->subject.($c->teacher ? ' ('.$c->teacher->name.')' : '');
        }
        if (SecondaryClass::ready()) {
            foreach ($student->secondaryEnrolments()->allBranches()->with('secondaryClass')
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', $today))->get() as $e) {
                SecondaryClassController::stop($e);
                $lines[] = __('Secondary').' '.($e->secondaryClass ? $e->secondaryClass->label() : '');
            }
        }

        return $lines;
    }

    /** Make-ups still booked after today for the student: left alone, the admin decides. */
    public static function bookedMakeups(Student $student): array
    {
        $after = today()->toDateString();
        $lines = MakeupLesson::allBranches()->with('oneToOneClass')->where('student_id', $student->id)->where('status', 'scheduled')
            ->whereDate('makeup_date', '>', $after)->get()
            ->map(fn ($m) => ($m->oneToOneClass->subject ?? __('1-to-1')).' '.$m->makeup_date->format('d/m'));
        if (SecondaryMakeup::ready()) {
            $lines = $lines->concat(SecondaryMakeup::allBranches()->with('secondaryClass')->where('student_id', $student->id)
                ->where('status', 'scheduled')->whereDate('makeup_date', '>', $after)->get()
                ->map(fn ($m) => ($m->secondaryClass->subject ?? __('Secondary')).' '.$m->makeup_date->format('d/m')));
        }

        return $lines->all();
    }

    /** Classes stopped since the student was last made Inactive. */
    public static function stoppedSinceInactive(Student $student): array
    {
        $log = ActivityLog::query()->where('subject_type', Student::class)->where('subject_id', $student->id)
            ->where('action', 'updated')->where('changes', 'like', '%"is_active"%')->latest('id')->get()
            ->first(fn ($l) => ! ($l->changes['is_active'][1] ?? true));
        if (! $log) {
            return [];
        }
        $from = $log->created_at->toDateString();
        $lines = $student->oneToOneClasses()->with('teacher')
            ->where(fn ($q) => $q->whereDate('end_date', '>=', $from)->orWhere(fn ($w) => $w->where('is_active', false)->whereDate('updated_at', '>=', $from)))
            ->get()->map(fn ($c) => __('1-to-1').' '.$c->subject.($c->teacher ? ' ('.$c->teacher->name.')' : ''));
        if (SecondaryClass::ready()) {
            $lines = $lines->concat($student->secondaryEnrolments()->allBranches()->with('secondaryClass')->whereDate('end_date', '>=', $from)->get()
                ->map(fn ($e) => __('Secondary').' '.($e->secondaryClass ? $e->secondaryClass->label() : '')));
        }

        return $lines->unique()->values()->all();
    }
}
