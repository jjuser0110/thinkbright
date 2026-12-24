<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A class given another teacher, fee or commission %: before effective_date it had old_value, so lessons
 * already taught keep their teacher and their commission.
 */
class ClassTermChange extends Model
{
    public const FIELDS = ['teacher_id', 'monthly_fee', 'commission_percent'];

    protected $fillable = ['classable_type', 'classable_id', 'field', 'old_value', 'effective_date'];

    protected $casts = ['effective_date' => 'date'];

    private static ?bool $ready = null;

    /** Changes per class object (a WeakMap: gone with the object). */
    private static ?\WeakMap $cache = null;

    /** False until the database update has run. */
    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasTable('class_term_changes');
    }

    /** Changes of one class, oldest first. */
    public static function of(Model $class): Collection
    {
        if (! self::ready() || ! $class->exists) {
            return collect();
        }
        if (! isset(self::$cache[$class])) {
            self::preload([$class]);
        }

        return self::$cache[$class];
    }

    /** Read the changes of many classes with one query (for long lists). */
    public static function preload(iterable $classes): void
    {
        if (! self::ready()) {
            return;
        }
        self::$cache ??= new \WeakMap;
        foreach (collect($classes)->filter(fn ($c) => $c->exists)->groupBy(fn ($c) => get_class($c)) as $type => $items) {
            $rows = self::where('classable_type', $type)->whereIn('classable_id', $items->map(fn ($c) => $c->getKey())->unique()->all())
                ->orderBy('effective_date')->orderBy('id')->get()->groupBy('classable_id');
            foreach ($items as $class) {
                self::$cache[$class] = $rows->get($class->getKey(), collect());
            }
        }
    }

    /** The teacher, fee or commission % the class had on that date. */
    public static function valueOn(Model $class, string $field, CarbonInterface|string $date): mixed
    {
        $date = Carbon::parse($date);
        $change = self::of($class)->first(fn ($c) => $c->field === $field && $c->effective_date->gt($date));

        return $change ? $change->old_value : $class->{$field};
    }

    public static function teacherOn(Model $class, CarbonInterface|string $date): int
    {
        return (int) self::valueOn($class, 'teacher_id', $date);
    }

    /** Only classes this teacher has now or had before (check each date with teacherOn). */
    public static function whereTaughtBy($query, int $teacherId)
    {
        $before = self::ready() ? self::where('classable_type', get_class($query->getModel()))->where('field', 'teacher_id')
            ->where('old_value', (string) $teacherId)->pluck('classable_id')->all() : [];

        return $query->where(fn ($q) => $q->where('teacher_id', $teacherId)->orWhereIn('id', $before));
    }

    /** Usual first day of a change: today, or tomorrow when today's lesson is already taught. */
    public static function defaultFrom(Model $class): Carbon
    {
        $taught = ClassAttendance::allBranches()->where('attendable_type', get_class($class))->where('attendable_id', $class->getKey())
            ->whereIn('status', ClassAttendance::ATTENDED)->whereDate('date', today())->exists();

        return $taught ? today()->addDay() : today();
    }

    /**
     * Keep the old teacher, fee and commission % for the lessons before the change ($class->changeFrom, else
     * defaultFrom). Called from the class models' updating event.
     */
    public static function remember(Model $class): void
    {
        if (! self::ready() || ! $class->exists || ! $class->isDirty(self::FIELDS)) {
            return;
        }
        $from = $class->changeFrom ? Carbon::parse($class->changeFrom)->startOfDay() : self::defaultFrom($class);
        $start = $class->getOriginal('start_date');
        foreach (self::FIELDS as $field) {
            if (! $class->isDirty($field)) {
                continue;
            }
            $rows = self::where('classable_type', get_class($class))->where('classable_id', $class->getKey())->where('field', $field);
            // What it was on the day before the change; changes from that day on are replaced by this one.
            $next = (clone $rows)->whereDate('effective_date', '>=', $from)->orderBy('effective_date')->orderBy('id')->first();
            $old = $next ? $next->old_value : $class->getOriginal($field);
            (clone $rows)->whereDate('effective_date', '>=', $from)->delete();
            $started = ! $start || Carbon::parse($start)->lt($from);
            if ($started && (float) $old !== (float) $class->{$field}) {
                self::create(['classable_type' => get_class($class), 'classable_id' => $class->getKey(), 'field' => $field,
                    'old_value' => $old, 'effective_date' => $from]);
            }
        }
        self::$cache = null;
    }

    /** True when the class has lessons somebody was or will be paid for: it must not be deleted. */
    public static function hasTaughtLessons(Model $class): bool
    {
        return ClassAttendance::allBranches()->where('attendable_type', get_class($class))->where('attendable_id', $class->getKey())
            ->whereIn('status', ClassAttendance::ATTENDED)->exists()
            || ($class instanceof OneToOneClass && MakeupLesson::allBranches()->where('one_to_one_class_id', $class->id)
                ->whereIn('attendance', ClassAttendance::ATTENDED)->exists());
    }
}
