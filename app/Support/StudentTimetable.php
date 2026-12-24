<?php

namespace App\Support;

use App\Models\ClassAttendance;
use App\Models\ClassTermChange;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use App\Models\SecondaryMakeup;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * One student's week, as it really takes place: 1-to-1 and secondary lessons with their make-ups, cover teachers,
 * lessons moved or cancelled, and leave.
 */
class StudentTimetable
{
    /** @return Collection<int, Collection>  ISO day (1-7) => slots sorted by time; Sat / Sun only when used */
    public static function week(Student $student, ?\Carbon\CarbonInterface $monday = null): Collection
    {
        // 1-to-1 lessons of one real week (this week by default): make-ups, cover teachers and leave included.
        $monday ??= WeekTimetable::monday();
        $sunday = $monday->copy()->addDays(6);
        $slots = collect();
        foreach (WeekTimetable::rows($monday, null)->where('student_id', $student->id) as $r) {
            $label = ['cover' => __('Cover'), 'makeup' => __('Make-up'), 'leave' => __('On leave'), 'cancelled' => __('Cancelled')][$r['kind']] ?? null;
            $slots->push(['day' => \Carbon\Carbon::parse($r['date'])->dayOfWeekIso, 'start' => $r['start'], 'time' => $r['start'].'–'.$r['end'],
                'title' => ($label ? $label.': ' : '').$r['subject'].' (1-to-1)', 'teacher' => $r['kind'] === 'cancelled' ? null : $r['teacher'], 'kind' => in_array($r['kind'], ['cover', 'makeup'], true) ? 'makeup' : 'class']);
        }

        if (SecondaryClass::ready()) {
            $slots = $slots->concat(self::secondary($student, $monday, $sunday));
        }

        $days = collect([1, 2, 3, 4, 5])->merge($slots->pluck('day')->filter(fn ($d) => $d > 5))->unique()->sort()->values();

        return $days->mapWithKeys(fn ($d) => [$d => $slots->where('day', $d)->sortBy('start')->values()]);
    }

    /** Secondary (group) lessons of the student that week. */
    private static function secondary(Student $student, CarbonInterface $monday, CarbonInterface $sunday): Collection
    {
        $enrolments = SecondaryEnrolment::allBranches()->with('secondaryClass')->where('student_id', $student->id)->get()
            ->filter(fn ($e) => $e->secondaryClass?->is_active);
        $enrolled = fn (int $classId, $date) => $enrolments->contains(fn ($e) => $e->secondary_class_id === $classId
            && $e->start_date->lte($date) && (! $e->end_date || $e->end_date->gte($date)));
        $leaves = StudentLeave::allBranches()->forOneToOne()->where('student_id', $student->id)
            ->whereDate('start_date', '<=', $sunday)->whereDate('end_date', '>=', $monday)->get();
        $makeups = SecondaryMakeup::ready() ? SecondaryMakeup::allBranches()->with(['secondaryClass', 'teacher'])->whereNotNull('plan')
            ->where(fn ($q) => $q->where('student_id', $student->id)
                ->orWhere(fn ($w) => $w->whereNull('student_id')->whereIn('secondary_class_id', $enrolments->pluck('secondary_class_id'))))
            ->where(fn ($q) => $q->whereBetween('missed_date', [$monday->toDateString(), $sunday->toDateString()])
                ->orWhereBetween('makeup_date', [$monday->toDateString(), $sunday->toDateString()]))->get() : collect();
        $cancelled = ClassAttendance::allBranches()->where('attendable_type', SecondaryClass::class)->where('status', 'cancelled')
            ->whereBetween('date', [$monday->toDateString(), $sunday->toDateString()])->get()->map(fn ($a) => $a->attendable_id.':'.$a->date->toDateString());
        $teachers = User::allBranches()->pluck('name', 'id');
        $slot = fn (CarbonInterface $date, string $start, string $end, string $subject, ?string $teacher, ?string $label = null, string $kind = 'class') => [
            'day' => $date->dayOfWeekIso, 'start' => substr($start, 0, 5), 'time' => substr($start, 0, 5).'–'.substr($end, 0, 5),
            'title' => ($label ? $label.': ' : '').$subject.' ('.__('Secondary').')', 'teacher' => $teacher, 'kind' => $kind];

        $slots = collect();
        foreach (ClassSessions::between($enrolments->pluck('secondaryClass')->unique('id'), $monday, $sunday) as ['date' => $date, 'class' => $c]) {
            if (! $enrolled($c->id, $date)) {
                continue;
            }
            $m = $makeups->first(fn ($m) => ! $m->student_id && $m->secondary_class_id === $c->id && $m->missed_date->isSameDay($date));
            $teacher = $teachers[ClassTermChange::teacherOn($c, $date)] ?? null;
            $slots->push(match (true) {
                $m?->plan === 'makeup' => $slot($date, $c->start_time, $c->end_time, $c->subject, null,
                    __('Moved to :date', ['date' => $m->makeup_date->format('d M').' '.substr($m->start_time, 0, 5)]), 'makeup'),
                $m?->plan === 'none', $m?->plan !== 'cover' && $cancelled->contains($c->id.':'.$date->toDateString()) => $slot($date, $c->start_time, $c->end_time, $c->subject, null, __('Cancelled')),
                $leaves->contains(fn ($l) => $date->betweenIncluded($l->start_date, $l->end_date)) => $slot($date, $c->start_time, $c->end_time, $c->subject, $teacher, __('On leave')),
                $m?->plan === 'cover' => $slot($date, $c->start_time, $c->end_time, $c->subject, $m->teacher?->name, __('Cover'), 'makeup'),
                default => $slot($date, $c->start_time, $c->end_time, $c->subject, $teacher),
            });
        }
        // Make-ups on another day: the whole class's (for those in it on the missed day), and the student's own in another class.
        foreach ($makeups->whereIn('plan', ['makeup', 'join']) as $m) {
            if ($m->secondaryClass && $m->makeup_date?->betweenIncluded($monday, $sunday) && ($m->student_id || $enrolled($m->secondary_class_id, $m->missed_date))) {
                $slots->push($slot($m->makeup_date, $m->start_time, $m->end_time, $m->secondaryClass->subject, $m->teacher?->name, __('Make-up'), 'makeup'));
            }
        }

        return $slots;
    }
}
