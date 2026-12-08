<?php

namespace App\Support;

use App\Models\BankAccount;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Model;

/**
 * Money in / out of a bank account that belongs to another record (a salary, an expense...).
 * Each source has at most one transaction; the account balance is the sum of its transactions.
 */
class BankLedger
{
    /** Money out (debit) of $accountId for $source; replaces the source's earlier transaction. */
    public static function debit(Model $source, int $accountId, float $amount, string $date, string $description): Transaction
    {
        return self::write($source, $accountId, -abs($amount), 'withdraw', $date, $description);
    }

    /** Money in (credit) to $accountId for $source; replaces the source's earlier transaction. */
    public static function credit(Model $source, int $accountId, float $amount, string $date, string $description): Transaction
    {
        return self::write($source, $accountId, abs($amount), 'deposit', $date, $description);
    }

    /** Remove the transaction of $source (if any) and fix the balance. */
    public static function remove(Model $source): void
    {
        foreach (self::of($source)->get() as $transaction) {
            $account = $transaction->bank_account_id;
            $transaction->delete();
            self::recalculate($account);
        }
    }

    public static function for(Model $source): ?Transaction
    {
        return self::of($source)->first();
    }

    private static function write(Model $source, int $accountId, float $amount, string $type, string $date, string $description): Transaction
    {
        $old = self::for($source);
        $transaction = $old ?? new Transaction();
        $oldAccount = $old?->bank_account_id;
        $transaction->fill(['date' => $date, 'bank_account_id' => $accountId, 'type' => $type, 'description' => $description, 'amount' => $amount]);
        $transaction->source()->associate($source);
        $transaction->save();

        self::recalculate($accountId);
        if ($oldAccount && $oldAccount !== $accountId) {
            self::recalculate($oldAccount);
        }

        return $transaction;
    }

    private static function of(Model $source)
    {
        return Transaction::allBranches()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey());
    }

    private static function recalculate(int $accountId): void
    {
        $account = BankAccount::allBranches()->find($accountId);
        $account?->update(['amount' => Transaction::allBranches()->where('bank_account_id', $accountId)->sum('amount')]);
    }
}
