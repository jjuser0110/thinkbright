<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /** Default values used when a setting has never been saved. */
    public const DEFAULTS = [
        'daycare_fee' => 350,
        'bath_lunch_fee' => 160,
        // Daycare and bath & lunch per day = monthly fee / Mon-Fri days of that month, unless a fixed
        // per-day price is set here (empty = work it out).
        'daycare_daily_fee' => null,
        'bath_lunch_daily_fee' => null,
        // TT Add and Transport Add: price, charged per day or per month.
        'tt_add_fee' => 0,
        'tt_add_mode' => 'day',
        'transport_add_fee' => 0,
        'transport_add_mode' => 'day',
        // Teacher commission % filled in for a new 1-to-1 class.
        'one_to_one_commission' => 50,
        // 1-to-1: most lessons charged in one month; one lesson = monthly fee / this.
        'one_to_one_lessons' => 4,
        // Monthly fee filled in for a new 1-to-1 class (4 lessons x RM55).
        'one_to_one_fee' => 220,
        // Off (default): bills use the full monthly fees. On: daycare / bath & lunch less absent and leave days,
        // 1-to-1 by lessons (cancelled ones not charged).
        'bill_by_attendance' => 0,
        // Lunches from this day on are paid with "Pay caterer"; earlier ones are never asked for.
        'lunch_caterer_start' => '2026-12-01',
    ];

    public static function get(string $key, $default = null)
    {
        $all = Cache::rememberForever('settings', fn () => static::pluck('value', 'key')->all());

        return $all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function set(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings');
    }

    public static function daycareFee(): float
    {
        return (float) static::get('daycare_fee');
    }

    public static function bathLunchFee(): float
    {
        return (float) static::get('bath_lunch_fee');
    }

    /** Charged per lunch eaten by a student who does not take Bath & Lunch. */
    public static function lunchMealPrice(): float
    {
        $v = static::get('lunch_meal_price');

        return $v === null || $v === '' ? 6.0 : (float) $v;
    }

    /** Mon-Fri days in a month: the daily price of daycare and bath & lunch is the monthly fee divided by this. */
    public static function weekdaysIn(int $year, int $month): int
    {
        $day = \Carbon\Carbon::create($year, $month, 1);
        $count = 0;
        for ($d = $day->copy(); $d->month === $day->month; $d->addDay()) {
            $count += $d->isWeekday() ? 1 : 0;
        }

        return max(1, $count);
    }

    /** A fixed per-day price set in Fee Setting ('daycare' or 'bath_lunch'), or null to divide the monthly fee. */
    public static function dailyFee(string $service): ?float
    {
        $v = static::get($service.'_daily_fee');

        return $v === null || $v === '' ? null : (float) $v;
    }

    /** TT Add / Transport Add ('tt_add' or 'transport_add'): price and 'day' or 'month'. */
    public static function extraFee(string $service): float
    {
        return (float) static::get($service.'_fee');
    }

    public static function extraMode(string $service): string
    {
        return static::get($service.'_mode') === 'month' ? 'month' : 'day';
    }

    public static function oneToOneCommission(): float
    {
        return (float) static::get('one_to_one_commission');
    }

    public static function billByAttendance(): bool
    {
        return (bool) (int) static::get('bill_by_attendance');
    }

    public static function oneToOneFee(): float
    {
        return (float) static::get('one_to_one_fee');
    }

    public static function oneToOneLessons(): int
    {
        return max(1, (int) static::get('one_to_one_lessons'));
    }
}
