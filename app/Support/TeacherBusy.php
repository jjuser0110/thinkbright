<?php

namespace App\Support;

use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\SecondaryMakeup;
use Carbon\Carbon;

/** Which teachers are taken on one date and time, and why (1-to-1 or secondary class, make-up or leave). */
class TeacherBusy
{
    /** @return array<int, string> teacher id => reason */
    public static function at($date, string $start, string $end, ?int $exceptMakeupId = null, ?int $exceptClassId = null): array
    {
        $date = Carbon::parse($date)->startOfDay();
        $start = substr($start, 0, 5);
        $end = substr($end, 0, 5);
        $overlaps = fn ($s, $e) => substr($s, 0, 5) < $end && substr($e, 0, 5) > $start;
        $busy = [];

        $leaves = LeaveApplication::where('status', 'approved')->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->get();
        foreach ($leaves->filter(fn ($l) => $l->coversLesson($date, $start, $end)) as $l) {
            $busy[$l->user_id] = __('On leave');
        }

        $classes = OneToOneClass::with('student')->where('is_active', true)->where('day', $date->dayOfWeekIso)
            ->when($exceptClassId, fn ($q, $id) => $q->whereKeyNot($id))
            ->whereDate('start_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date))->get();
        foreach ($classes as $c) {
            if ($overlaps($c->start_time, $c->end_time)) {
                $busy[$c->teacher_id] ??= $c->timeRange().' '.$c->subject.' · '.$c->student?->name;
            }
        }

        $makeups = MakeupLesson::with(['student', 'oneToOneClass'])->where('status', 'scheduled')->whereDate('makeup_date', $date)
            ->when($exceptMakeupId, fn ($q, $id) => $q->whereKeyNot($id))->get();
        foreach ($makeups as $m) {
            if ($m->teacher_id && $m->start_time && $overlaps($m->start_time, $m->end_time)) {
                $busy[$m->teacher_id] ??= __('Make-up').' '.$m->timeRange().' '.$m->oneToOneClass?->subject.' · '.$m->student?->name;
            }
        }

        // Secondary classes that day, with whole-class make-ups and covers (then the make-up / cover teacher is taken).
        if (SecondaryClass::ready()) {
            $sessions = ClassSessions::between(SecondaryClass::where('is_active', true)->get(), $date, $date);
            foreach (SecondaryMakeup::adjust($sessions, null, $date, $date) as $s) {
                $class = $s['class'];
                if ($overlaps($class->start_time, $class->end_time)) {
                    $busy[(int) (($s['makeup'] ?? null)?->teacher_id ?? $class->teacher_id)] ??= $class->timeRange().' '.$class->subject.' · '.$class->levelName();
                }
            }
        }

        return $busy;
    }
}
