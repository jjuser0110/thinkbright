<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class TransportAssignment extends Model
{
    use Concerns\BelongsToBranch;

    public const PERIODS = ['am' => 'Morning', 'pm' => 'Afternoon'];

    protected $fillable = ['student_id', 'school_id', 'period', 'driver_id', 'teacher_id', 'pickup_time', 'days', 'week_start', 'note'];

    protected $casts = ['days' => 'array', 'week_start' => 'date'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id')->withoutGlobalScopes();
    }

    public function adjustments()
    {
        return $this->hasMany(TransportAdjustment::class);
    }

    /** Branch of the student. */
    public function inheritedBranchId(): ?int
    {
        return $this->student_id ? Student::allBranches()->whereKey($this->student_id)->value('branch_id') : null;
    }

    public function appliesOn(CarbonInterface $date): bool
    {
        if (! in_array($date->dayOfWeekIso, array_map('intval', $this->days ?? []), true)) {
            return false;
        }

        return ! $this->week_start || $this->week_start->toDateString() === $date->copy()->startOfWeek()->toDateString();
    }

    /** Pickup time: its own, else the school's preset time for the period. */
    public function time(): ?string
    {
        $time = $this->pickup_time ?: ($this->period === 'am' ? $this->school?->am_pickup_time : $this->school?->pm_pickup_time);

        return $time ? substr($time, 0, 5) : null;
    }

    public function personName(): ?string
    {
        return $this->driver?->name ?? $this->teacher?->name;
    }

    public function daysLabel(): string
    {
        return collect($this->days)->sort()->map(fn ($d) => __(substr(OneToOneClass::DAYS[(int) $d] ?? '', 0, 3)))->implode(', ');
    }
}
