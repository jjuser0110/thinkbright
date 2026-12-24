<?php

namespace App\Support;

use App\Models\ClassTermChange;
use App\Models\DaycareAttendance;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\Student;
use Carbon\Carbon;

/**
 * How a student's bill for one month is worked out. By default (Setting "bill_by_attendance" off)
 * every fee is the full monthly fee. With it on:
 *   - Daycare ("Tuition"), bath & lunch, bath, lunch, tea break and transport: the monthly fee (paid in advance),
 *     less last month's absent and on-leave days (Mon-Fri); days of a month whose next bill is already paid go
 *     on the first unpaid bill after it (leaveCredit). Single lunches / tea breaks also go on the next bill.
 *     Price per day = monthly fee / Mon-Fri days of that month (Dec 2026: 23 days, RM300 -> RM13.04),
 *     or the fixed per-day price when one is set in Fee Setting.
 *   - 1-to-1: one line per class. Price per lesson = monthly fee / Setting "1-to-1 lessons"
 *     (4: RM220 -> RM55). Lessons = the class's lessons that month (5 Fridays: 5 x RM55 = RM275).
 *     Lessons with no make-up come off a later bill (MakeupLesson::deductionLines), not their own month's.
 * A 1-to-1 or secondary fee changed from a date: lessons before it keep the old fee (see classFee).
 */
class FeeBreakdown
{
    public static function for(Student $student, int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $byAttendance = Setting::billByAttendance();

        // Fees are collected in advance: days off of a month come off a later bill (the next one not paid yet).
        $credits = $byAttendance ? self::leaveCredit($student->id, $start) : [];

        $out = self::perDay($student, $start, $credits) + [
            'one_to_one' => self::oneToOne($student, $start, $end, $byAttendance),
            // 1-to-1 lessons of earlier months with no make-up, taken off this bill.
            'one_to_one_off' => \App\Models\MakeupLesson::deductionLines($student->id, $year, $month),
            'secondary' => self::secondary($student, $start->year, $start->month, $byAttendance),
            // Secondary lessons of earlier months with no make-up, taken off this bill.
            'secondary_off' => \App\Models\SecondaryMakeup::deductionsFor($student->id, $year, $month)
                ->map(fn ($d) => ['subject' => $d['subject'], 'date' => $d['date']->format('j M Y'), 'amount' => $d['amount']])->values()->all(),
        ];
        $out['unused'] = self::unused($student, $out, $credits);

        return $out;
    }

    /** Daycare, food and transport of self::for(): the monthly fee less the days off in $credits (see leaveCredit). */
    private static function perDay(Student $student, Carbon $start, array $credits): array
    {
        [$year, $month] = [$start->year, $start->month];
        $weekdays = Setting::weekdaysIn($year, $month);

        // A month's days off come off a service only when that month's bill charged it (a month with no bill: always).
        $bills = $credits ? self::billsOf($student->id) : collect();
        $charged = fn (string $service, string $ym) => ! $bills->has($ym) || (float) $bills[$ym]->{self::BILL_COLUMN[$service]} > 0;

        $perDay = function (bool $taken, float $monthly, string $service) use ($weekdays, $credits, $charged) {
            if (! $taken) {
                return null;
            }
            $daily = Setting::dailyFee($service) ?? round($monthly / $weekdays, 2);
            $lines = [];
            foreach ($credits as $c) {
                if (! $charged($service, $c['ym'])) {
                    continue;
                }
                // Round the amount only: RM350 / 23 days * 1 day = RM15.22.
                $amount = Setting::dailyFee($service) !== null ? Setting::dailyFee($service) * $c['days'] : $monthly * $c['days'] / $c['weekdays'];
                $lines[] = ['month' => $c['month'], 'days' => $c['days'], 'daily' => round(Setting::dailyFee($service) ?? $monthly / $c['weekdays'], 2),
                    'amount' => round(min($monthly, $amount), 2)];
            }
            $off = round(array_sum(array_column($lines, 'amount')), 2);

            return ['amount' => max(0.0, round($monthly - $off, 2)), 'daily' => $daily, 'days' => null, 'absent' => 0,
                'monthly' => $monthly, 'credit' => $off, 'credits' => $lines];
        };

        // Single lunches and tea breaks of students who do not take them monthly, at the price typed that day
        // (each saved with the bill it goes on: the month after the day, see LunchList).
        $single = LunchList::chargesOf($student->id, $year, $month);

        return [
            'daycare' => $perDay((bool) $student->daycare, (float) ($student->daycare_fee ?? Setting::daycareFee()), 'daycare'),
            'bath_lunch' => $student->bath_lunch
                ? $perDay(true, (float) ($student->bath_lunch_fee ?? Setting::bathLunchFee()), 'bath_lunch')
                : null,
            'bath' => $perDay((bool) $student->bath, (float) $student->bath_fee, 'bath'),
            'lunch' => self::withMeals($perDay((bool) $student->lunch, (float) $student->lunch_fee, 'lunch'), $single['lunch']),
            'tea_break' => self::withMeals($perDay((bool) $student->tea_break, (float) $student->tea_break_fee, 'tea_break'), $single['tea_break']),
            'transport' => $perDay((bool) $student->transport, (float) $student->transport_fee, 'transport'),
        ];
    }

    /** Monthly fee of a per-day service as the student's form has it (kept when the service is switched off). */
    private const FEE = ['daycare' => 'daycare_fee', 'bath_lunch' => 'bath_lunch_fee', 'bath' => 'bath_fee', 'lunch' => 'lunch_fee', 'tea_break' => 'tea_break_fee', 'transport' => 'transport_fee'];

    /**
     * Deductions this bill can not take off their own amount, so they are not lost: days off of a service the
     * student has stopped (when the bill of the month of those days had it), and days off or lessons with no
     * make-up worth more than the service's amount this month. They come off the bill's total (accounts.credit),
     * and what the whole bill can not take goes on to the next bill not paid yet (see BillRefresh).
     *
     * @return list<array{label: string, amount: float}>
     */
    private static function unused(Student $student, array $fee, array $credits): array
    {
        $lines = [];
        $bills = null;
        foreach (self::FEE as $service => $column) {
            $taken = $fee[$service] ?? null;
            if ($taken) {
                $left = round((float) ($taken['credit'] ?? 0) - (float) ($taken['monthly'] ?? 0), 2);
                if ($left > 0.004) {
                    $lines[] = ['label' => self::LABELS[$service].' '.__('leave').' '.collect($taken['credits'] ?? [])->pluck('month')->implode(', '), 'amount' => $left];
                }

                continue;
            }
            $monthly = (float) ($student->{$column} ?? ($service === 'daycare' ? Setting::daycareFee() : ($service === 'bath_lunch' ? Setting::bathLunchFee() : 0)));
            if (! $credits || $monthly <= 0 || $student->{$service}) {
                continue;
            }
            $bills ??= self::billsOf($student->id);
            foreach ($credits as $c) {
                // Only when that month's bill charged the service (it was taken then).
                if ((float) ($bills->get($c['ym'])?->{self::BILL_COLUMN[$service]} ?? 0) <= 0) {
                    continue;
                }
                $amount = round(min($monthly, Setting::dailyFee($service) !== null ? Setting::dailyFee($service) * $c['days'] : $monthly * $c['days'] / $c['weekdays']), 2);
                $lines[] = ['label' => self::LABELS[$service].' '.__('leave').' '.$c['month'].' ('.$c['days'].' '.__('days').')', 'amount' => $amount];
            }
        }
        foreach (['one_to_one' => '1-to-1', 'secondary' => 'Secondary'] as $key => $label) {
            $left = round(collect($fee[$key.'_off'] ?? [])->sum('amount') - collect($fee[$key] ?? [])->sum('amount'), 2);
            if ($left > 0.004) {
                $lines[] = ['label' => $label.' '.__('no make-up'), 'amount' => $left];
            }
        }

        return $lines;
    }

    /** All the student's bills, keyed YYYY-MM. */
    private static function billsOf(int $studentId): \Illuminate\Support\Collection
    {
        return \App\Models\Account::allBranches()->with(['month' => fn ($q) => $q->withoutGlobalScopes()])->where('student_id', $studentId)->get()
            ->filter(fn ($a) => $a->month)->keyBy(fn ($a) => sprintf('%04d-%02d', $a->month->year, $a->month->month));
    }

    private const LABELS = ['daycare' => 'Daycare', 'bath_lunch' => 'Bath & Lunch', 'bath' => 'Bath', 'lunch' => 'Lunch', 'tea_break' => 'Tea break', 'transport' => 'Transport'];

    /** The bill column each per-day service is saved in. */
    public const BILL_COLUMN = ['daycare' => 'tuition', 'bath_lunch' => 'food', 'bath' => 'food', 'lunch' => 'food', 'tea_break' => 'food', 'transport' => 'transport'];

    /** Mon-Fri days a student is marked Absent or On leave (daycare attendance; parent leave writes it too) in a month. */
    public static function absentDays(int $studentId, Carbon $monthStart, $markedBy = null): int
    {
        return DaycareAttendance::allBranches()->where('student_id', $studentId)->whereIn('status', ['absent', 'leave'])
            ->whereBetween('date', [$monthStart->copy()->startOfMonth()->toDateString(), $monthStart->copy()->endOfMonth()->toDateString()])
            ->when($markedBy, fn ($q) => $q->where('updated_at', '<=', $markedBy))
            ->pluck('date')->filter(fn ($d) => Carbon::parse($d)->isWeekday())->count();
    }

    /** True once the migration adding accounts.leave_days_used has run. */
    public static function tracksLeaveDays(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('accounts', 'leave_days_used');
    }

    /** True once the migration adding accounts.makeups_used has run. */
    public static function tracksMakeups(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('accounts', 'makeups_used');
    }

    /** When "changes go on the next bill" started (kept on first use): bills before it took their own month's days off. */
    public static function nextMonthRuleSince(): Carbon
    {
        $v = Setting::get('bill_next_month_since');
        if (! $v) {
            $v = now()->toDateTimeString();
            Setting::set('bill_next_month_since', $v);
        }

        return Carbon::parse($v);
    }

    /** The student's paid bills, keyed YYYY-MM. */
    public static function paidBills(int $studentId): \Illuminate\Support\Collection
    {
        return \App\Models\Account::allBranches()->with(['month' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('student_id', $studentId)->whereNotNull('paid')->get()
            ->filter(fn ($a) => $a->month)->keyBy(fn ($a) => sprintf('%04d-%02d', $a->month->year, $a->month->month));
    }

    /** The first month from $ym (YYYY-MM) on whose bill is not paid yet: where a credit or deduction can still go. */
    public static function firstUnpaidMonth(int $studentId, string $ym): string
    {
        $paid = self::paidBills($studentId);
        $m = Carbon::parse($ym.'-01');
        while ($paid->has($m->format('Y-m'))) {
            $m->addMonth();
        }

        return $m->format('Y-m');
    }

    /**
     * Days off (leave, absent) that come off this bill. Fees are paid in advance, so the days of a month come
     * off the next bill; when that one is already paid, the first unpaid one after it. Worked out from the
     * attendance each time (a leave cancelled before the bill is paid takes the credit away). A paid bill
     * keeps the days it took in leave_days_used, so they are never taken twice, and it never changes.
     *
     * @return list<array{days: int, weekdays: int, month: string, ym: string}>
     */
    public static function leaveCredit(int $studentId, Carbon $monthStart): array
    {
        $paid = self::paidBills($studentId);
        $here = $monthStart->copy()->startOfMonth();
        $track = self::tracksLeaveDays();
        $make = fn (Carbon $m, int $days) => ['days' => $days, 'weekdays' => Setting::weekdaysIn($m->year, $m->month),
            'month' => $m->format('M Y'), 'ym' => $m->format('Y-m')];

        if ($bill = $paid->get($here->format('Y-m'))) {
            // A paid bill shows what it took when it was paid.
            return $track ? collect((array) ($bill->leave_days_used ?? []))->filter()
                ->map(fn ($days, $ym) => $make(Carbon::parse($ym.'-01'), (int) $days))->values()->all() : [];
        }

        // Days already taken by bills, per month of the days.
        $since = self::nextMonthRuleSince();
        $used = [];
        foreach ($paid as $ym => $bill) {
            foreach ((array) ($track ? $bill->leave_days_used : null) as $from => $days) {
                $used[$from] = ($used[$from] ?? 0) + (int) $days;
            }
            if ($bill->leave_days_used === null && Carbon::parse($bill->paid)->lt($since)) {
                // Paid before this rule: that bill took its own month's days off marked by then.
                $used[$ym] = ($used[$ym] ?? 0) + self::absentDays($studentId, Carbon::parse($ym.'-01'), $bill->paid);
            }
        }
        // Unpaid bills of months over before this rule were worked out the old way (own month's days off).
        $old = \App\Models\Account::allBranches()->with(['month' => fn ($q) => $q->withoutGlobalScopes()])->where('student_id', $studentId)->whereNull('paid')->get()
            ->filter(fn ($a) => $a->month && sprintf('%04d-%02d', $a->month->year, $a->month->month) < $since->format('Y-m'));
        foreach ($old as $bill) {
            $ym = sprintf('%04d-%02d', $bill->month->year, $bill->month->month);
            $used[$ym] = ($used[$ym] ?? 0) + self::absentDays($studentId, Carbon::parse($ym.'-01'), $bill->updated_at);
        }

        $out = [];
        // Last month always; earlier months too while the bills after them are paid. Without the
        // leave_days_used column nothing records what a paid bill took, so only last month.
        $back = $track ? 12 : 1;
        for ($i = 1, $m = $here->copy()->subMonth(); $i <= $back; $i++, $m->subMonth()) {
            if ($i > 1 && ! $paid->has($m->copy()->addMonth()->format('Y-m'))) {
                break; // the month after is not paid: these days go on that bill
            }
            $days = self::absentDays($studentId, $m) - ($used[$m->format('Y-m')] ?? 0);
            if ($days > 0) {
                $out[] = $make($m->copy(), $days);
            }
        }

        return array_reverse($out);
    }

    /** What a bill takes off when it is paid: month of the days => days, saved in leave_days_used. */
    public static function leaveDaysTaken(int $studentId, Carbon $monthStart): array
    {
        return collect(self::leaveCredit($studentId, $monthStart))->mapWithKeys(fn ($c) => [$c['ym'] => $c['days']])->all();
    }

    /** "leave Dec 2026 (3 days) -RM39.12" (one per month) for a per-day service with days off, else ''. */
    public static function creditNote(?array $fee): string
    {
        return collect($fee['credits'] ?? [])->map(fn ($c) => 'leave '.$c['month'].' ('.$c['days'].' '.($c['days'] > 1 ? 'days' : 'day').') -RM'.number_format($c['amount'], 2))
            ->implode(' - ');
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
    public const SERVICES = ['daycare' => 'Daycare'] + self::FOOD + ['food' => 'Bath & meals, not split', 'one_to_one' => '1-to-1', 'secondary' => 'Secondary class', 'transport' => 'Transport', 'other' => 'Deposit, material & others', 'credit' => 'Credit'];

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
        // Deductions taken off the total (see BillRefresh::total): their own line, not in "others".
        $parts['credit'] = -(float) $account->credit;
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
            if ($parts === null) {
                // Only the food is needed here: not the classes of the month.
                $start = Carbon::create((int) $account->month->year, (int) $account->month->month, 1)->startOfDay();
                $parts = self::perDay($account->student, $start, Setting::billByAttendance() ? self::leaveCredit($account->student_id, $start) : []);
            }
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
            if ($note = self::creditNote($parts[$service] ?? null)) {
                $name .= ' - '.$note;
            }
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
    /**
     * Secondary classes of the month. By attendance (like 1-to-1): every lesson the student is enrolled for
     * is charged at monthly fee / Setting "1-to-1 lessons" (RM160 / 4 = RM40; 5 Wednesdays = RM200), joining
     * or leaving mid-month by the lessons in between. Lessons with no make-up come off a later bill.
     */
    private static function secondary(Student $student, int $year, int $month, bool $byLessons = false): array
    {
        if (! \App\Models\SecondaryClass::ready()) {
            return [];
        }
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $cap = Setting::oneToOneLessons();

        return \App\Models\SecondaryEnrolment::allBranches()->with('secondaryClass')->where('student_id', $student->id)->inMonth($year, $month)->get()
            ->filter(fn ($e) => $e->secondaryClass && $e->secondaryClass->is_active)->groupBy('secondary_class_id')
            ->map(function ($enrolments) use ($byLessons, $start, $end, $cap) {
                $c = $enrolments->first()->secondaryClass;
                $line = ['subject' => $c->subject, 'level' => $c->levelName(), 'amount' => round(self::classFee($c, ClassSessions::between([$c], $start, $end)->pluck('date'), $end), 2)];
                if (! $byLessons) {
                    return $line;
                }
                $dates = collect();
                foreach ($enrolments as $e) {
                    $from = $e->start_date ? $e->start_date->copy()->max($start) : $start;
                    $to = $e->end_date ? $e->end_date->copy()->min($end) : $end;
                    if ($from->lte($to)) {
                        $dates = $dates->merge(ClassSessions::between([$c], $from, $to)->map(fn ($s) => $s['date']->toDateString()));
                    }
                }
                $dates = $dates->unique();
                $lessons = $dates->count();
                $fee = self::classFee($c, $dates, $end);

                return array_merge($line, ['price' => round($fee / $cap, 2), 'lessons' => $lessons,
                    'amount' => round($fee * $lessons / $cap, 2)]);
            })->values()->all();
    }

    /**
     * The monthly fee of a class for these lessons: each lesson at the fee the class had that day, so a month
     * with 3 lessons before a change from RM200 to RM400 and 1 after it is RM250. No lessons: its fee on $end.
     */
    private static function classFee(\Illuminate\Database\Eloquent\Model $class, iterable $dates, Carbon $end): float
    {
        $dates = collect($dates);
        if ($dates->isEmpty()) {
            return (float) ClassTermChange::valueOn($class, 'monthly_fee', $end);
        }

        return $dates->avg(fn ($d) => (float) ClassTermChange::valueOn($class, 'monthly_fee', $d));
    }

    /** One line per 1-to-1 class running in the month. */
    private static function oneToOne(Student $student, Carbon $start, Carbon $end, bool $byLessons): array
    {
        $cap = Setting::oneToOneLessons();
        $classes = OneToOneClass::allBranches()->where('student_id', $student->id)->activeInMonth($start->year, $start->month)->get();
        ClassTermChange::preload($classes);
        $lines = [];

        foreach ($classes as $class) {
            $dates = ClassSessions::between([$class], $start, $end)->pluck('date');
            $fee = self::classFee($class, $dates, $end);
            if (! $byLessons) {
                $lines[] = ['subject' => $class->subject, 'price' => round($fee, 2), 'lessons' => null, 'amount' => round($fee, 2), 'cancelled' => []];

                continue;
            }
            // Every lesson of the month is charged (a month with 5 Fridays: 5 lessons). Fees are paid in
            // advance: a cancelled lesson comes off a later bill through the Make-up list, never this one.
            $lessons = $dates->count();
            $price = round($fee / $cap, 2);

            $lines[] = [
                'subject' => $class->subject,
                'price' => $price,
                'lessons' => $lessons,
                'amount' => round($fee * $lessons / $cap, 2),
                'cancelled' => [],
            ];
        }

        return $lines;
    }
}
