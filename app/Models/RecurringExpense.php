<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A regular expense set up once (rent, driver pay, bills) that is confirmed as paid each month. */
class RecurringExpense extends Model
{
    use Concerns\BelongsToBranch;
    use SoftDeletes;

    public const EVERY = [1 => 'Every month', 2 => 'Every 2 months', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year'];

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

    /** True when this expense is due in month "YYYY-MM" (active, inside start/end, on its every-N-months step). */
    public function isDue(string $ym): bool
    {
        if (! $this->is_active || $ym < $this->start_ym || ($this->end_ym && $ym > $this->end_ym)) {
            return false;
        }
        $months = Carbon::createFromFormat('!Y-m', $ym)->diffInMonths(Carbon::createFromFormat('!Y-m', $this->start_ym), true);

        return ((int) round($months)) % max(1, (int) $this->every_months) === 0;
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

    /** Usual pay date in that month (day kept inside the month). */
    public function dateIn(string $ym): string
    {
        $d = Carbon::createFromFormat('!Y-m', $ym);

        return $d->day(min((int) $this->day, $d->daysInMonth))->toDateString();
    }

    public function categoryLabel(): string
    {
        return __(Payment::CATEGORIES[$this->category] ?? $this->category);
    }

    public function everyLabel(): string
    {
        return __(self::EVERY[$this->every_months] ?? 'Every :n months', ['n' => $this->every_months]);
    }
}
