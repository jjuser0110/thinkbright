<?php

namespace App\Support;

use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use Carbon\Carbon;

/** Which teachers are taken on one date and time, and why (class, make-up or leave). */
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
        foreach ($leaves as $l) {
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

        return $busy;
    }
}
