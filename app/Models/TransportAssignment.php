<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class TransportAssignment extends Model
{
    use Concerns\BelongsToBranch;

    /**
     * One pickup a day per student (school to centre). The old "period" column stays only for
     * old rows; new rows are always 'pm'.
     */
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

    /** Pickup time: its own, else the school's preset pickup time. */
    public function time(): ?string
    {
        $time = $this->pickup_time ?: ($this->school?->pm_pickup_time ?: $this->school?->am_pickup_time);

        return $time ? substr($time, 0, 5) : null;
    }

    public function personName(): ?string
    {
        return $this->driver?->name ?? $this->teacher?->name;
    }

    /**
     * Every-week assignments of the same student that share a day with this one (a student is
     * picked up once a day). One-week-only assignments may sit on top of an every-week one.
     */
    public function overlapping()
    {
        if ($this->week_start) {
            return collect();
        }

        return static::where('student_id', $this->student_id)->whereNull('week_start')
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->id))->get()
            ->filter(fn ($o) => array_intersect(array_map('intval', $o->days ?? []), array_map('intval', $this->days ?? [])));
    }

    /** This assignment and those of other students on the same trip: same driver, school, time, days, week and note. */
    public function sameTrip(): \Illuminate\Support\Collection
    {
        $days = fn ($a) => collect($a->days)->map(fn ($d) => (int) $d)->sort()->values()->all();

        return static::where('driver_id', $this->driver_id)->where('teacher_id', $this->teacher_id)->where('school_id', $this->school_id)
            ->where('pickup_time', $this->pickup_time)->where('week_start', $this->week_start?->toDateString())->where('branch_id', $this->branch_id)->get()
            ->filter(fn ($a) => $a->is($this) || ($days($a) === $days($this) && (string) $a->note === (string) $this->note));
    }

    public function daysLabel(): string
    {
        return collect($this->days)->sort()->map(fn ($d) => __(substr(OneToOneClass::DAYS[(int) $d] ?? '', 0, 3)))->implode(', ');
    }
}
