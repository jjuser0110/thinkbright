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
 *   - Daycare ("Tuition"), bath & lunch, bath, lunch and tea break: monthly fee less absent and on-leave days (Mon-Fri).
 *     Price per day = monthly fee / Mon-Fri days of that month (Dec 2026: 23 days, RM300 -> RM13.04),
 *     or the fixed per-day price when one is set in Fee Setting.
 *   - 1-to-1: one line per class. Price per lesson = monthly fee / Setting "1-to-1 lessons"
 *     (4: RM220 -> RM55). Lessons = the class's lessons that month (at most 4) minus cancelled ones.
 */
class FeeBreakdown
{
    public static function for(Student $student, int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $weekdays = Setting::weekdaysIn($year, $month);
        $byAttendance = Setting::billByAttendance();

        // Mon-Fri days the student was absent or on leave this month.
        $absent = $byAttendance
            ? DaycareAttendance::allBranches()->where('student_id', $student->id)->whereIn('status', ['absent', 'leave'])
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])->pluck('date')
                ->filter(fn ($d) => Carbon::parse($d)->isWeekday())->count()
            : 0;

        $perDay = function (bool $taken, float $monthly, string $service) use ($absent, $weekdays, $byAttendance) {
            if (! $taken) {
                return null;
            }
            $daily = Setting::dailyFee($service) ?? round($monthly / $weekdays, 2);
            if (! $byAttendance) {
                return ['amount' => $monthly, 'daily' => $daily, 'days' => null, 'absent' => 0, 'monthly' => $monthly];
            }

            return ['amount' => max(0.0, round($monthly - $daily * $absent, 2)), 'daily' => $daily,
                'days' => $weekdays - $absent, 'absent' => $absent, 'monthly' => $monthly];
        };

        // Single lunches and tea breaks of students who do not take them monthly, at the price typed that day.
        $single = LunchList::chargesOf($student->id, $year, $month);

        return [
            'daycare' => $perDay((bool) $student->daycare, (float) ($student->daycare_fee ?? Setting::daycareFee()), 'daycare'),
            'bath_lunch' => $student->bath_lunch
                ? $perDay(true, (float) ($student->bath_lunch_fee ?? Setting::bathLunchFee()), 'bath_lunch')
                : null,
            'bath' => $perDay((bool) $student->bath, (float) $student->bath_fee, 'bath'),
            'lunch' => self::withMeals($perDay((bool) $student->lunch, (float) $student->lunch_fee, 'lunch'), $single['lunch']),
            'tea_break' => self::withMeals($perDay((bool) $student->tea_break, (float) $student->tea_break_fee, 'tea_break'), $single['tea_break']),
            'one_to_one' => self::oneToOne($student, $start, $end, $byAttendance),
            'secondary' => self::secondary($student, $start->year, $start->month),
        ];
    }

    /** What the food amount of a bill can hold (English names, for receipts). */
    public const FOOD = ['bath_lunch' => 'Bath & Lunch', 'bath' => 'Bath', 'lunch' => 'Lunch', 'tea_break' => 'Tea Break'];

    /**
     * The food amount of a bill, split by service. Only when the parts still add up to the bill: a bill changed by
     * hand, or a student whose services changed since, stays one "bath_lunch" amount.
     *
     * @param  array|null  $parts  self::for() of that student and month, when already worked out
     * @return array<string, float> key of FOOD => amount (more than 0)
     */
    public static function foodParts(\App\Models\Account $account, ?array $parts = null): array
    {
        return self::splitFood($account, $parts) ?? ['bath_lunch' => (float) $account->food];
    }

    /** Where the money of a bill comes from, in the order of the reports. */
    public const SERVICES = ['daycare' => 'Daycare'] + self::FOOD + ['food' => 'Bath & meals, not split', 'one_to_one' => '1-to-1', 'secondary' => 'Secondary class', 'transport' => 'Transport', 'other' => 'Deposit, material & others'];

    /**
     * A bill's total split by service (key of SERVICES => amount). Food that can not be split is 'food';
     * 'other' is the rest, so the parts always add up to the total.
     *
     * @return array<string, float>
     */
    public static function services(\App\Models\Account $account): array
    {
        $parts = ['daycare' => (float) $account->tuition, 'one_to_one' => (float) $account->one_to_one, 'secondary' => (float) $account->secondary, 'transport' => (float) $account->transport]
            + (self::splitFood($account) ?? ['food' => (float) $account->food]);
        $parts['other'] = round((float) $account->total - array_sum($parts), 2);

        return array_filter($parts, fn ($v) => abs($v) >= 0.005);
    }

    /** The food amount per service, or null when the parts do not add up to the bill. */
    private static function splitFood(\App\Models\Account $account, ?array $parts = null): ?array
    {
        $food = (float) $account->food;
        if ($food <= 0) {
            return [];
        }
        if ($account->student && $account->month) {
            $parts ??= self::for($account->student, (int) $account->month->year, (int) $account->month->month);
            $split = array_filter(array_map(fn ($k) => (float) ($parts[$k]['amount'] ?? 0), array_combine(array_keys(self::FOOD), array_keys(self::FOOD))), fn ($v) => $v > 0);
            if (abs(array_sum($split) - $food) < 0.005) {
                return $split;
            }
        }

        return null;
    }

    /**
     * foodParts() as receipt lines. Single lunches and tea breaks get their own line with the dates:
     * "Lunch (14/12)", "Lunch RM6.00 x 2 (7/12, 8/12)".
     *
     * @return list<array{service: string, name: string, cost: float}>
     */
    public static function foodLines(\App\Models\Account $account): array
    {
        $parts = $account->student && $account->month ? self::for($account->student, (int) $account->month->year, (int) $account->month->month) : [];
        $lines = [];
        foreach (self::foodParts($account, $parts ?: null) as $service => $cost) {
            $name = self::FOOD[$service];
            $meals = $parts[$service]['meals'] ?? [];
            $monthly = round($cost - ($meals ? $parts[$service]['meals_total'] : 0), 2);
            if ($monthly > 0) {
                $lines[] = ['service' => $service, 'name' => $name, 'cost' => $monthly];
            }
            foreach (collect($meals)->groupBy(fn ($m) => number_format($m['price'], 2, '.', '')) as $price => $same) {
                $lines[] = ['service' => $service, 'cost' => round((float) $price * $same->count(), 2),
                    'name' => $name.($same->count() > 1 ? ' RM'.$price.' x '.$same->count() : '').' ('.$same->pluck('date')->implode(', ').')'];
            }
        }

        return $lines;
    }

    /** Add single meals ('meals': date and price of each, 'meals_total') to a monthly amount, if any. */
    private static function withMeals(?array $fee, array $meals): ?array
    {
        if (! $meals) {
            return $fee;
        }
        $sum = round(array_sum(array_column($meals, 'price')), 2);
        $fee ??= ['amount' => 0.0, 'daily' => 0.0, 'days' => null, 'absent' => 0, 'monthly' => 0.0];

        return ['amount' => round($fee['amount'] + $sum, 2), 'meals' => $meals, 'meals_total' => $sum] + $fee;
    }

    /** One line per secondary class the student is in for at least part of the month: its full monthly fee. */
    private static function secondary(Student $student, int $year, int $month): array
    {
        if (! \App\Models\SecondaryClass::ready()) {
            return [];
        }

        return \App\Models\SecondaryEnrolment::allBranches()->with('secondaryClass')->where('student_id', $student->id)->inMonth($year, $month)->get()
            ->pluck('secondaryClass')->filter(fn ($c) => $c && $c->is_active)->unique('id')
            ->map(fn ($c) => ['subject' => $c->subject, 'level' => $c->levelName(), 'amount' => (float) $c->monthly_fee])->values()->all();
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
