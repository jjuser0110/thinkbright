<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A class moved to another weekday: before effective_date it met on old_day (see ClassSessions::dayOn). */
class ClassScheduleChange extends Model
{
    protected $fillable = ['schedulable_type', 'schedulable_id', 'old_day', 'old_start_time', 'old_end_time', 'effective_date'];

    protected $casts = ['effective_date' => 'date'];

    private static ?bool $ready = null;

    /** Changes per class object (a WeakMap: gone with the object). */
    private static ?\WeakMap $cache = null;

    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasTable('class_schedule_changes');
    }

    /** Changes of one class, oldest first. */
    public static function of(Model $class): \Illuminate\Support\Collection
    {
        if (! self::ready() || ! $class->exists) {
            return collect();
        }
        self::$cache ??= new \WeakMap;

        return self::$cache[$class] ??= self::where('schedulable_type', get_class($class))->where('schedulable_id', $class->getKey())
            ->orderBy('effective_date')->orderBy('id')->get();
    }

    /**
     * Keep the old weekday when a class that has started moves to another one (from today on).
     * Called from the class models' updating event.
     */
    public static function remember(Model $class): void
    {
        if (! self::ready() || ! $class->exists || ! $class->isDirty('day')) {
            return;
        }
        $start = $class->getOriginal('start_date');
        if ($start && \Carbon\Carbon::parse($start)->gte(today())) {
            return; // not started yet: nothing before today to keep
        }
        self::create(['schedulable_type' => get_class($class), 'schedulable_id' => $class->getKey(), 'old_day' => (int) $class->getOriginal('day'),
            'old_start_time' => $class->getOriginal('start_time'), 'old_end_time' => $class->getOriginal('end_time'), 'effective_date' => today()]);
        self::$cache = null;
    }
}
