<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\LunchDay;
use App\Models\LunchSettlement;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Paying the lunch caterer: one payment for every unpaid lunch up to a date, and undoing it. */
class LunchCaterer
{
    /** Lunches before this day are never asked for (paid in cash before this was used). */
    public static function start(): string
    {
        return (string) Setting::get('lunch_caterer_start');
    }

    /** False until the tables are migrated: nothing is shown then. */
    public static function ready(): bool
    {
        return Schema::hasColumn('lunch_settlements', 'up_to') && Schema::hasColumn('payments', 'lunch_settlement_id');
    }

    /**
     * Give each lunch expense its "lunch_date": the lunch day's date; typed in by hand, the date in its
     * title "(02/12/2026)", else the day it was added, kept inside its own month.
     */
    public static function withDates(Collection $lunches): Collection
    {
        $days = LunchDay::allBranches()->whereIn('id', $lunches->where('source_type', LunchDay::class)->pluck('source_id'))->get(['id', 'date'])->pluck('date', 'id');

        return $lunches->each(function ($p) use ($days) {
            $first = Carbon::create((int) $p->year, (int) $p->month, 1);
            $last = $first->copy()->endOfMonth()->startOfDay();
            $date = $p->source_type === LunchDay::class ? $days->get($p->source_id) : null;
            if (! $date && preg_match('~\((\d{2})/(\d{2})/(\d{4})\)~', (string) $p->title, $m)
                && checkdate((int) $m[2], (int) $m[1], (int) $m[3]) && $first->isSameMonth("$m[3]-$m[2]-$m[1]")) {
                $date = Carbon::create((int) $m[3], (int) $m[2], (int) $m[1]);
            }
            $p->lunch_date = $date ?? ($p->created_at ?? $first)->copy()->startOfDay()->max($first)->min($last);
        });
    }

    /**
     * Unpaid lunches from the start date up to $upTo, oldest first: of one branch, or of the branches being viewed.
     * Lunches that have their own bank payment (older ones, or typed in by hand) are paid already.
     *
     * @return Collection<int, Payment>
     */
    public static function unpaid(string $upTo, ?int $branchId = null, bool $lock = false): Collection
    {
        if (! self::ready()) {
            return collect();
        }
        $start = self::start();
        $lunches = ($branchId ? Payment::ofBranch($branchId) : Payment::whereNotNull('branch_id'))->where('category', 'lunch')
            ->whereNull('lunch_settlement_id')->where('year', '>=', (int) substr($start, 0, 4))
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $banked = Transaction::allBranches()->where('source_type', (new Payment)->getMorphClass())->whereIn('source_id', $lunches->pluck('id'))->pluck('source_id');

        return self::withDates($lunches->whereNotIn('id', $banked))
            ->filter(fn ($p) => $p->lunch_date->toDateString() >= $start && $p->lunch_date->toDateString() <= $upTo)
            ->sortBy(fn ($p) => $p->lunch_date->toDateString())->values();
    }

    /**
     * Total, number of days and first day of some lunches (with dates), or null when nothing is owed.
     *
     * @return array{amount: float, days: int, since: Carbon}|null
     */
    public static function sum(Collection $lunches): ?array
    {
        $amount = round((float) $lunches->sum('amount'), 2);

        return $amount <= 0 ? null : ['amount' => $amount, 'days' => self::days($lunches), 'since' => $lunches->min('lunch_date')];
    }

    public static function days(Collection $lunches): int
    {
        return $lunches->unique(fn ($p) => $p->lunch_date->toDateString())->count();
    }

    /** "1 Dec – 7 Dec 2026" of some lunches (with dates). */
    public static function range(Collection $lunches): string
    {
        [$from, $to] = [$lunches->min('lunch_date'), $lunches->max('lunch_date')];

        return ($from->isSameDay($to) ? '' : $from->format($from->year === $to->year ? 'j M' : 'j M Y').' – ').$to->format('j M Y');
    }

    /**
     * Pay a branch's unpaid lunches up to a date: one settlement and, from a bank account, one bank payment.
     * Makes no expense. Null when there is nothing to pay.
     */
    public static function pay(Branch $branch, string $upTo, string $paidOn, ?int $bankAccountId, ?string $note = null): ?LunchSettlement
    {
        return DB::transaction(function () use ($branch, $upTo, $paidOn, $bankAccountId, $note) {
            $lunches = self::unpaid($upTo, $branch->id, true);   // locked: pressing twice pays once
            if (! $sum = self::sum($lunches)) {
                return null;
            }
            $settlement = new LunchSettlement(['up_to' => $upTo, 'amount' => $sum['amount'], 'paid_on' => $paidOn, 'bank_account_id' => $bankAccountId, 'note' => $note]);
            $settlement->branch_id = $branch->id;
            $settlement->save();
            Payment::ofBranch($branch->id)->whereIn('id', $lunches->pluck('id'))->update(['lunch_settlement_id' => $settlement->id]);
            if ($bankAccountId) {
                BankLedger::debit($settlement, $bankAccountId, $sum['amount'], $paidOn, __('Lunch caterer').' '.self::range($lunches));
            }

            return $settlement;
        });
    }

    /** Remove the payment and its bank payment; its lunches are unpaid again. */
    public static function undo(LunchSettlement $settlement): void
    {
        DB::transaction(function () use ($settlement) {
            BankLedger::remove($settlement);
            $settlement->payments()->withTrashed()->update(['lunch_settlement_id' => null]);
            $settlement->delete();
        });
    }
}
