<?php

namespace App\Support;

use App\Models\ClassAttendance;
use App\Models\DaycareAttendance;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\Student;
use Carbon\Carbon;

/**
 * How a student's bill for one month is worked out. By default (Setting "bill_by_attendance" off)
 * every fee is the full monthly fee. With it on:
 *   - Daycare ("Tuition") and bath & lunch: price per day x days present.
 *     Price per day = monthly fee / Setting "days in a month" (20: RM350 -> RM17.50).
 *     If no daycare attendance was taken in the branch that month, the full monthly fee is used.
 *     It is never more than the monthly fee (a month can have 21-23 school days).
 *   - 1-to-1: one line per class. Price per lesson = monthly fee / Setting "1-to-1 lessons"
 *     (4: RM220 -> RM55). Lessons = the class's lessons that month (at most 4) minus cancelled ones.
 */
class FeeBreakdown
{
    public static function for(Student $student, int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $days = Setting::daysPerMonth();
        $byAttendance = Setting::billByAttendance();

        $branchMarked = $byAttendance && DaycareAttendance::allBranches()->where('branch_id', $student->branch_id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])->exists();
        $present = $branchMarked
            ? DaycareAttendance::allBranches()->where('student_id', $student->id)->where('status', 'present')
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])->count()
            : null;

        $perDay = function (bool $taken, float $monthly) use ($present, $days) {
            if (! $taken) {
                return null;
            }
            $daily = round($monthly / $days, 2);

            return $present === null
                ? ['amount' => $monthly, 'daily' => $daily, 'days' => null]
                // Never more than the monthly fee, even in a month with more school days.
                : ['amount' => min(round($daily * $present, 2), $monthly), 'daily' => $daily, 'days' => $present];
        };

        return [
            'daycare' => $perDay((bool) $student->daycare, (float) ($student->daycare_fee ?? Setting::daycareFee())),
            'bath_lunch' => $student->bath_lunch
                ? $perDay(true, (float) ($student->bath_lunch_fee ?? Setting::bathLunchFee()))
                : self::meals($student, $start, $end),
            'one_to_one' => self::oneToOne($student, $start, $end, $byAttendance),
        ];
    }

    /** No Bath & Lunch, but on the Lunch list some days: price per meal x meals (null when none). */
    private static function meals(Student $student, Carbon $start, Carbon $end): ?array
    {
        $meals = \App\Support\LunchList::mealsOf($student->id, $start, $end);
        if (! $meals) {
            return null;
        }
        $price = Setting::lunchMealPrice();

        return ['amount' => round($price * $meals, 2), 'daily' => $price, 'days' => $meals, 'meals' => true];
    }

    /** One line per 1-to-1 class running in the month. */
    private static function oneToOne(Student $student, Carbon $start, Carbon $end, bool $byLessons): array
    {
        $cap = Setting::oneToOneLessons();
        $classes = OneToOneClass::allBranches()->where('student_id', $student->id)->activeInMonth($start->year, $start->month)->get();
        $lines = [];

        foreach ($classes as $class) {
            if (! $byLessons) {
                $lines[] = ['subject' => $class->subject, 'price' => (float) $class->monthly_fee, 'lessons' => null, 'amount' => (float) $class->monthly_fee, 'cancelled' => []];

                continue;
            }
            $lessons = ClassSessions::between([$class], $start, $end)->count();
            $cancelled = ClassAttendance::allBranches()->where('attendable_type', OneToOneClass::class)
                ->where('attendable_id', $class->id)->where('status', 'cancelled')
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->orderBy('date')->pluck('date')->map(fn ($d) => Carbon::parse($d));
            $charged = max(0, min($lessons, $cap) - $cancelled->count());
            $price = round((float) $class->monthly_fee / $cap, 2);

            $lines[] = [
                'subject' => $class->subject,
                'price' => $price,
                'lessons' => $charged,
                'amount' => round($price * $charged, 2),
                'cancelled' => $cancelled->map(fn ($d) => $d->format('j/n'))->values()->all(),
            ];
        }

        return $lines;
    }
}
