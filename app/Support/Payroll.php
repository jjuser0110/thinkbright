<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\Salary;
use Illuminate\Support\Facades\DB;

/**
 * Paying a salary: the admin ticks it as paid. That makes the payslip visible to the teacher,
 * records the salary as an expense (category "salary") and, when a bank account is chosen,
 * takes the money out of that account. Undo removes both again.
 */
class Payroll
{
    public static function markPaid(Salary $salary, ?int $bankAccountId, ?string $date = null): void
    {
        DB::transaction(function () use ($salary, $bankAccountId, $date) {
            $salary->forceFill(['paid_at' => $date ? $date.' '.now()->format('H:i:s') : now(), 'bank_account_id' => $bankAccountId ?: null])->save();
            self::sync($salary);
        });
    }

    public static function markUnpaid(Salary $salary): void
    {
        DB::transaction(function () use ($salary) {
            self::removeLinks($salary);
            $salary->forceFill(['paid_at' => null, 'bank_account_id' => null])->save();
        });
    }

    /** After a paid salary is edited: the expense and bank debit follow its amount. */
    public static function sync(Salary $salary): void
    {
        if (! $salary->paid_at) {
            return;
        }
        $amount = self::cost($salary);
        $expense = self::expense($salary) ?? new Payment();
        $expense->fill([
            'month' => $salary->month, 'year' => $salary->year, 'category' => 'salary', 'amount' => $amount,
            'title' => __('Salary').' - '.($salary->user?->name ?? '#'.$salary->user_id).' - '.$salary->year_month,
        ]);
        $expense->branch_id = $salary->branch_id;
        $expense->source()->associate($salary);
        $expense->save();

        if ($salary->bank_account_id) {
            BankLedger::debit($salary, (int) $salary->bank_account_id, $amount, $salary->paid_at->toDateString(), $expense->title);
        } else {
            BankLedger::remove($salary);
        }
    }

    public static function removeLinks(Salary $salary): void
    {
        BankLedger::remove($salary);
        self::expense($salary)?->delete();
    }

    public static function expense(Salary $salary): ?Payment
    {
        return Payment::allBranches()->where('source_type', $salary->getMorphClass())->where('source_id', $salary->getKey())->first();
    }

    /** What the centre pays: employer total (net pay + employer contributions), else net pay. */
    public static function cost(Salary $salary): float
    {
        return (float) ($salary->employer_total_paid ?: $salary->net_pay);
    }
}
