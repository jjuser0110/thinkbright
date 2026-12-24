<?php

namespace App\Support;

use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\User;
use Illuminate\Support\Collection;

/** Classes still running (or about to start) under a teacher who is Inactive or past the last day: they need a new teacher. */
class TeacherStatus
{
    /** Students this teacher still picks up in the usual plan (or a coming week). */
    public static function pickups(User $teacher): int
    {
        return \App\Models\TransportAssignment::allBranches()->where('teacher_id', $teacher->id)
            ->where(fn ($q) => $q->whereNull('week_start')->orWhereDate('week_start', '>=', today()->startOfWeek()))->distinct()->count('student_id');
    }

    /** @return Collection<int, array{label: string, url: string}> one teacher's, or (null) every inactive teacher's */
    public static function classesToHandOver(?User $teacher = null): Collection
    {
        $teachers = $teacher ? collect([$teacher->id]) : User::allBranches()->teachers()->get()->reject(fn ($t) => $t->worksOn(today()))->pluck('id');
        if ($teachers->isEmpty()) {
            return collect();
        }
        $today = today()->toDateString();
        $open = fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
        $list = OneToOneClass::with(['student', 'teacher'])->whereIn('teacher_id', $teachers)->where('is_active', true)->where($open)->get()
            ->map(fn ($c) => ['label' => __('1-to-1').' '.$c->subject.' · '.$c->student?->name.' ('.$c->teacher?->name.')', 'url' => route('one_to_one.edit', $c)]);
        if (SecondaryClass::ready()) {
            $list = $list->concat(SecondaryClass::with('teacher')->whereIn('teacher_id', $teachers)->running()->get()
                ->map(fn ($c) => ['label' => __('Secondary').' '.$c->subject.' · '.$c->levelName().' ('.$c->teacher?->name.')', 'url' => route('secondary.edit', $c)]));
        }

        return $list->values();
    }
}
