<?php

namespace App\Support;

use App\Models\ClassAttendance;
use App\Models\ClassTermChange;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * 1-to-1 commission for one teacher and one month, per completed lesson:
 *   lesson price  = class monthly fee / Setting "1-to-1 lessons" (RM220 / 4 = RM55)
 *   teaching      = lesson price x class commission % (normally 50%: RM27.50)
 *   handling      = % of the teaching commission of every teacher whose handling teacher this is (RM2.75). The % is set on
 *                   the handled teacher (users.handling_commission_percent), else Setting "handling_commission_percent" (10%)
 * A lesson is completed when its attendance is Attended (a 5th lesson in a month counts too).
 * Secondary (group) classes: the same per attended student (RM160 / 4 = RM40 x 50% = RM20 for each student there),
 *   to the teacher who taught that day (cover / make-up teacher if any). A student joining for a make-up counts for that class.
 * A cover teacher earns the lesson they covered; a make-up lesson earns its teacher when attended.
 * After a change of teacher, fee or commission %, lessons before it keep the old one (ClassTermChange).
 * Scheduled lessons in the month that were not completed are listed as "missed" (no commission).
 */
class Commission
{
    /** Handling % this teacher's handling teacher gets: the one set on this teacher, else the Fee Setting default. */
    public static function handlingPercent(?User $handled = null): float
    {
        if ($handled && $handled->handling_commission_percent !== null) {
            return (float) $handled->handling_commission_percent;
        }

        return (float) Setting::get('handling_commission_percent', 10);
    }

    /**
     * @param  Collection|null  $all  completedLessons() of the month, when already worked out (many teachers at once)
     * @return array{lessons: Collection, missed: Collection, handled: Collection, teaching: float, handling: float, total: float}
     */
    public static function forTeacher(User $teacher, int $year, int $month, ?Collection $all = null): array
    {
        $all ??= self::completedLessons($year, $month);
        $lessons = $all->where('teacher_id', $teacher->id)->values();
        $missed = self::missedLessons($teacher, $year, $month, $all);
        $handled = self::handledLessons($teacher, $year, $month, $all);
        $teaching = round($lessons->sum('commission'), 2);
        $handling = round($handled->sum('handling'), 2);

        return ['lessons' => $lessons, 'missed' => $missed, 'handled' => $handled,
            'teaching' => $teaching, 'handling' => $handling, 'total' => round($teaching + $handling, 2)];
    }

    /** Price of one lesson of the class (its fee now, or the one it had on $date). */
    public static function lessonPrice(\Illuminate\Database\Eloquent\Model $class, ?string $date = null): float
    {
        return round((float) ($date ? ClassTermChange::valueOn($class, 'monthly_fee', $date) : $class->monthly_fee) / Setting::oneToOneLessons(), 2);
    }

    /** Every completed lesson in the month: date, class, teacher_id, price, commission. */
    public static function completedLessons(int $year, int $month): Collection
    {
        [$from, $to] = self::range($year, $month);
        $lessons = collect();

        $covers = MakeupLesson::allBranches()->where('plan', 'cover')->whereNotNull('teacher_id')
            ->whereBetween('missed_date', [$from, $to])->get()
            ->keyBy(fn ($m) => $m->one_to_one_class_id.':'.$m->missed_date->toDateString());

        $marks = ClassAttendance::allBranches()->where('attendable_type', OneToOneClass::class)
            ->whereIn('status', ClassAttendance::ATTENDED)->whereBetween('date', [$from, $to])->get();
        $classes = OneToOneClass::allBranches()->whereIn('id', $marks->pluck('attendable_id')->unique())->with('student')->get()->keyBy('id');
        ClassTermChange::preload($classes);
        $taught = [];
        foreach ($marks as $mark) {
            if (! $class = $classes->get($mark->attendable_id)) continue;
            $date = Carbon::parse($mark->date)->toDateString();
            $cover = $covers->get($class->id.':'.$date);
            $taught[$class->id.':'.$date] = true;
            $lessons->push(self::line($class, $date, $cover?->teacher_id ?? ClassTermChange::teacherOn($class, $date), $cover ? 'cover' : 'lesson'));
        }

        if (\App\Models\SecondaryClass::ready()) {
            $marks = ClassAttendance::allBranches()->with('student')->where('attendable_type', \App\Models\SecondaryClass::class)
                ->whereIn('status', ClassAttendance::ATTENDED)->whereBetween('date', [$from, $to])->get();
            $groups = \App\Models\SecondaryClass::allBranches()->whereIn('id', $marks->pluck('attendable_id')->unique())->get()->keyBy('id');
            ClassTermChange::preload($groups);
            $who = [];
            foreach ($marks as $mark) {
                if ($class = $groups->get($mark->attendable_id)) {
                    $date = Carbon::parse($mark->date);
                    $key = $class->id.':'.$date->toDateString();
                    $who[$key] ??= (\App\Models\SecondaryMakeup::coverOn($class, $date) ?? \App\Models\SecondaryMakeup::classMakeupOn($class, $date));
                    $m = $who[$key];
                    $kind = $m ? ($m->plan === 'cover' ? 'cover' : 'makeup') : 'secondary';
                    $lessons->push(self::line($class, $date->toDateString(), (int) ($m?->teacher_id ?? ClassTermChange::teacherOn($class, $date)), $kind) + ['student' => $mark->student?->name]);
                }
            }
        }

        // Make-up lessons, and covered lessons the cover teacher marked (once only: not if the class's own attendance has it).
        $makeups = MakeupLesson::allBranches()->with('oneToOneClass.student')->whereIn('plan', ['makeup', 'cover'])
            ->whereIn('attendance', ClassAttendance::ATTENDED)->whereNotNull('teacher_id')
            ->whereBetween('makeup_date', [$from, $to])->get();
        ClassTermChange::preload($makeups->pluck('oneToOneClass')->filter());
        foreach ($makeups as $m) {
            $date = $m->makeup_date->toDateString();
            if (! $m->oneToOneClass || ($m->plan === 'cover' && isset($taught[$m->one_to_one_class_id.':'.$date]))) {
                continue;
            }
            $lessons->push(self::line($m->oneToOneClass, $date, $m->teacher_id, $m->plan));
        }

        return $lessons->sortBy('date')->values();
    }

    /** The teacher's scheduled lessons this month (up to today) that were not completed. */
    public static function missedLessons(User $teacher, int $year, int $month, ?Collection $all = null): Collection
    {
        [$from, $to] = self::range($year, $month);
        $to = min($to, now()->toDateString());
        if ($from > $to) {
            return collect();
        }
        $done = ($all ?? self::completedLessons($year, $month))->map(fn ($l) => $l['class']->id.':'.$l['date']);
        $covered = MakeupLesson::allBranches()->whereIn('plan', ['cover', 'makeup'])->whereBetween('missed_date', [$from, $to])->get()
            ->map(fn ($m) => $m->one_to_one_class_id.':'.$m->missed_date->toDateString());

        return collect(MakeupLesson::lessonsDuring($teacher->id, $from, $to))
            ->map(fn ($s) => self::line($s['class'], $s['date']->toDateString(), $teacher->id, 'missed'))
            ->reject(fn ($l) => $done->contains($l['class']->id.':'.$l['date']) || $covered->contains($l['class']->id.':'.$l['date']))
            ->values();
    }

    /**
     * Teachers this teacher handles, with their completed lessons and the handling commission
     * in the month (teachers with no lesson are listed too).
     *
     * @return Collection<int, array{teacher: User, percent: float, lessons: int, per_lesson: array, total: float}>
     */
    public static function handlingSummary(User $teacher, int $year, int $month): Collection
    {
        $lessons = self::handledLessons($teacher, $year, $month)->groupBy('teacher_id');

        return User::allBranches()->where('handling_teacher_id', $teacher->id)->orderBy('name')->get()
            ->map(function (User $t) use ($lessons) {
                $rows = $lessons->get($t->id, collect());

                return ['teacher' => $t, 'percent' => self::handlingPercent($t), 'lessons' => $rows->count(),
                    'per_lesson' => $rows->pluck('handling')->unique()->sort()->values()->all(),
                    'total' => round($rows->sum('handling'), 2)];
            });
    }

    /** Lessons of teachers this teacher handles, with the handling commission of each. */
    public static function handledLessons(User $teacher, int $year, int $month, ?Collection $all = null): Collection
    {
        $pct = User::allBranches()->where('handling_teacher_id', $teacher->id)->get()->mapWithKeys(fn (User $t) => [$t->id => self::handlingPercent($t)]);
        if ($pct->isEmpty()) {
            return collect();
        }

        return ($all ?? self::completedLessons($year, $month))->whereIn('teacher_id', $pct->keys()->all())
            ->map(fn ($l) => $l + ['handling' => round($l['commission'] * $pct[$l['teacher_id']] / 100, 2)])->values();
    }

    private static function line(\Illuminate\Database\Eloquent\Model $class, string $date, int $teacherId, string $kind): array
    {
        $price = self::lessonPrice($class, $date);

        return ['date' => $date, 'class' => $class, 'teacher_id' => $teacherId, 'kind' => $kind,
            'price' => $price, 'commission' => round($price * (float) ClassTermChange::valueOn($class, 'commission_percent', $date) / 100, 2)];
    }

    private static function range(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1);

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }
}
