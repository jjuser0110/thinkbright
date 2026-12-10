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
        // Daycare and bath & lunch per day = monthly fee / this many days.
        'days_per_month' => 20,
        // 1-to-1: most lessons charged in one month; one lesson = monthly fee / this.
        'one_to_one_lessons' => 4,
        // Monthly fee filled in for a new 1-to-1 class (4 lessons x RM55).
        'one_to_one_fee' => 220,
        // Off (default): bills use the full monthly fees. On: daycare / bath & lunch by days present,
        // 1-to-1 by lessons (cancelled ones not charged).
        'bill_by_attendance' => 0,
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

    public static function daysPerMonth(): int
    {
        return max(1, (int) static::get('days_per_month'));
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
