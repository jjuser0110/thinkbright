<?php

namespace App\Support;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Student;

/**
 * Keeps unpaid bills in step with what the student takes. Daycare, bath & lunch, transport and
 * 1-to-1 and secondary come from the student's form and classes; paid bills and past months are left alone.
 * Other columns (deposit, material, extras) are typed on the bill and never touched here.
 */
class BillRefresh
{
    public const AMOUNT_COLUMNS = [
        'tuition', 'tuition_extra', 'one_to_one', 'secondary', 'food', 'transport', 'transport_extra',
        'deposit', 'material', 'registration', 'extra', 'extra_2',
    ];

    /** The four amounts a student's enrolment sets for a month (null = not taken). */
    public static function values(Student $student, int $year, int $month): array
    {
        $charges = $student->monthlyCharges($year, $month);
        $food = $charges['bath_lunch'] + $charges['bath'] + $charges['lunch'] + $charges['tea_break'];

        return [
            'tuition' => $student->daycare ? $charges['daycare'] : null,
            // Bath & Lunch, Bath, Lunch and Tea break together, single lunches and tea breaks included.
            'food' => $student->bath_lunch || $food > 0 ? $food : null,
            'transport' => $student->transport ? $charges['transport'] : null,
            'one_to_one' => $charges['one_to_one'] > 0 ? $charges['one_to_one'] : null,
        ] + (\App\Models\SecondaryClass::ready() ? ['secondary' => $charges['secondary'] > 0 ? $charges['secondary'] : null] : []);
    }

    public static function total(Account $account): float
    {
        return array_sum(array_map(fn ($c) => (float) $account->{$c}, self::AMOUNT_COLUMNS));
    }

    /** Update one unpaid bill. Returns true when something changed. */
    public static function account(Account $account): bool
    {
        if ($account->paid || ! $account->student || ! $account->month) {
            return false;
        }
        $account->fill(self::values($account->student, (int) $account->month->year, (int) $account->month->month));
        $account->total = self::total($account);
        if (! $account->isDirty()) {
            return false;
        }
        $account->save();

        return true;
    }

    /** After a student's services or 1-to-1 classes change: their unpaid bills of this month and later. */
    public static function student(Student $student): int
    {
        $accounts = Account::allBranches()->with(['month', 'student'])->where('student_id', $student->id)->whereNull('paid')->get()
            ->filter(fn ($a) => $a->month && ! self::isPast($a->month));

        return $accounts->filter(fn ($a) => self::account($a))->count();
    }

    /** Unpaid bills of a month that has not ended yet (or of any month when $force). */
    public static function month(AccountMonth $month, bool $force = false): int
    {
        if (! $force && self::isPast($month)) {
            return self::onceUnderNextMonthRule($month);
        }

        return $month->accounts()->whereNull('paid')->with(['student.school', 'month'])->get()
            ->filter(fn ($a) => self::account($a))->count();
    }

    /**
     * The month "changes go on the next bill" started: its unpaid bills may have been worked out the old way
     * (taking that month's own days off). Once that month is over, work each of them out once more under the
     * new rule (marked by an empty leave_days_used), so those days come off only the next bill.
     */
    private static function onceUnderNextMonthRule(AccountMonth $month): int
    {
        $ym = sprintf('%04d-%02d', (int) $month->year, (int) $month->month);
        if (! FeeBreakdown::tracksLeaveDays() || $ym !== FeeBreakdown::nextMonthRuleSince()->format('Y-m')) {
            return 0;
        }

        return $month->accounts()->whereNull('paid')->whereNull('leave_days_used')->with(['student.school', 'month'])->get()
            ->filter(function ($a) {
                $changed = self::account($a);
                $a->forceFill(['leave_days_used' => []])->saveQuietly();

                return $changed;
            })->count();
    }

    public static function isPast(AccountMonth $month): bool
    {
        return sprintf('%04d-%02d', (int) $month->year, (int) $month->month) < now()->format('Y-m');
    }
}
