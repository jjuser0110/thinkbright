<?php

namespace App\Support;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Student;
use Carbon\Carbon;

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

    /**
     * The bill's total: its amounts less its credit (deductions its own services could not take, see
     * FeeBreakdown::unused, and those carried from earlier bills). Credit is never more than the amounts:
     * the rest stays in credit_left for the next bill not paid yet.
     */
    public static function total(Account $account): float
    {
        $gross = round(array_sum(array_map(fn ($c) => (float) $account->{$c}, self::AMOUNT_COLUMNS)), 2);
        if (! self::tracksCredit()) {
            return $gross;
        }
        $due = round((float) $account->credit + (float) $account->credit_left, 2);
        $take = round(min($due, max(0.0, $gross)), 2);
        $account->credit = $take > 0 ? $take : null;
        $account->credit_left = $due - $take > 0.004 ? round($due - $take, 2) : null;

        return round($gross - $take, 2);
    }

    /** True once the migration adding accounts.credit has run. */
    public static function tracksCredit(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('accounts', 'credit_left');
    }

    /** Work out the bill's credit again: what its services could not take, and what earlier bills pass on. */
    public static function credit(Account $account, Student $student, int $year, int $month): void
    {
        if (! self::tracksCredit()) {
            return;
        }
        $unused = round(collect(FeeBreakdown::for($student, $year, $month)['unused'])->sum('amount'), 2);
        $in = self::carryIn($account, $year, $month);
        $account->credit_in = $in > 0 ? $in : null;
        $account->credit = round($unused + $in, 2) ?: null;
        $account->credit_left = null;
    }

    /**
     * Credit earlier bills could not take, that this bill takes: going back from last month while the bills are
     * paid (credit goes to the next bill not paid yet), up to the first one not paid. What a paid bill took
     * from before it (credit_in, kept when it was paid) is not passed on again.
     */
    public static function carryIn(Account $account, int $year, int $month): float
    {
        $bills = Account::allBranches()->with(['month' => fn ($q) => $q->withoutGlobalScopes()])->where('student_id', $account->student_id)
            ->when($account->exists, fn ($q) => $q->whereKeyNot($account->id))->get()
            ->filter(fn ($a) => $a->month)->keyBy(fn ($a) => sprintf('%04d-%02d', $a->month->year, $a->month->month));
        $sum = 0.0;
        $m = Carbon::create($year, $month, 1);
        for ($i = 0; $i < 12; $i++) {
            $bill = $bills->get($m->subMonth()->format('Y-m'));
            if (! $bill) {
                continue;
            }
            $sum += (float) $bill->credit_left;
            if (! $bill->paid) {
                break;
            }
            $sum -= (float) $bill->credit_in;
        }

        return max(0.0, round($sum, 2));
    }

    /** Update one unpaid bill. Returns true when something changed. */
    public static function account(Account $account): bool
    {
        if ($account->paid || ! $account->student || ! $account->month) {
            return false;
        }
        $account->fill(self::values($account->student, (int) $account->month->year, (int) $account->month->month));
        self::credit($account, $account->student, (int) $account->month->year, (int) $account->month->month);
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
            ->filter(fn ($a) => $a->month && ! self::isPast($a->month))
            ->sortBy(fn ($a) => sprintf('%04d-%02d', $a->month->year, $a->month->month)); // earlier bills pass credit on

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
