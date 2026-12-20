<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/** A regular expense set up once (rent, driver pay, bills) that is confirmed as paid each month. */
class RecurringExpense extends Model
{
    use Concerns\BelongsToBranch;
    use SoftDeletes;


    protected $fillable = ['title', 'category', 'amount', 'amount_varies', 'bank_account_id', 'day', 'every_months', 'start_ym', 'end_ym', 'is_active', 'description'];

    protected $casts = ['skipped' => 'array', 'amount_varies' => 'boolean', 'is_active' => 'boolean'];

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class)->withoutGlobalScopes();
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** True when this bill is due in month "YYYY-MM": active and inside start/end (every month). */
    public function isDue(string $ym): bool
    {
        return $this->is_active && $ym >= $this->start_ym && (! $this->end_ym || $ym <= $this->end_ym);
    }

    public function isSkipped(string $ym): bool
    {
        return in_array($ym, $this->skipped ?? [], true);
    }

    /** The expense recorded for month "YYYY-MM", if any. */
    public function paymentFor(string $ym): ?Payment
    {
        [$y, $m] = explode('-', $ym);

        return $this->payments()->where('year', $y)->whereIn('month', [$m, (string) (int) $m])->first();
    }

    /**
     * Every bill due up to this month that is neither paid nor skipped, oldest month first,
     * for the branch being viewed (or all). The amount is the usual one; null when none is set.
     *
     * @return Collection<int, array{bill: self, month: Carbon, amount: ?float}>
     */
    public static function unpaid(): Collection
    {
        $bills = self::with('branch')->where('is_active', true)->orderBy('title')->get();
        $paid = Payment::whereIn('recurring_expense_id', $bills->pluck('id'))->get(['recurring_expense_id', 'year', 'month'])
            ->mapWithKeys(fn ($p) => [$p->recurring_expense_id.'|'.sprintf('%04d-%02d', $p->year, $p->month) => true]);
        $unpaid = collect();
        foreach ($bills as $bill) {
            for ($m = Carbon::createFromFormat('!Y-m', $bill->start_ym); $m->lte(now()); $m = $m->copy()->addMonth()) {
                $ym = $m->format('Y-m');
                if ($bill->isDue($ym) && ! $bill->isSkipped($ym) && ! $paid->has($bill->id.'|'.$ym)) {
                    $unpaid->push(['bill' => $bill, 'month' => $m, 'amount' => $bill->amount === null ? null : (float) $bill->amount]);
                }
            }
        }

        return $unpaid->sortBy(fn ($u) => $u['month']->format('Y-m'))->values();
    }

    /** Pay date suggested on the Expenses page: today for this month, else the 1st of that month. */
    public function dateIn(string $ym): string
    {
        return $ym === now()->format('Y-m') ? now()->toDateString() : Carbon::createFromFormat('!Y-m', $ym)->startOfMonth()->toDateString();
    }

    public function categoryLabel(): string
    {
        return __(Payment::CATEGORIES[$this->category] ?? $this->category);
    }
}
