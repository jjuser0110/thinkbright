<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A secondary class: a group of secondary school students with one teacher, one weekly lesson of 2 hours.
 * Seats: Form 1 - 3 at most 8 students, Form 4 - 6 at most 6 (changeable per class). Many classes may run at
 * the same time; one student or one teacher can only be in one place at a time.
 */
class SecondaryClass extends Model
{
    use Concerns\BelongsToBranch;

    /** level => [name, seats]. */
    /** Each form is its own class level. Seats: Form 1 - 3 up to 8 students, Form 4 - 6 up to 6 (changeable per class). */
    public const LEVELS = ['form1' => ['Form 1', 8], 'form2' => ['Form 2', 8], 'form3' => ['Form 3', 8], 'form4' => ['Form 4', 6], 'form5' => ['Form 5', 6], 'form6' => ['Form 6', 6]];

    public const HOURS = 2;

    protected $fillable = ['level', 'subject', 'teacher_id', 'day', 'start_time', 'end_time', 'capacity', 'monthly_fee', 'commission_percent', 'start_date', 'end_date', 'is_active', 'remarks'];

    protected $casts = ['monthly_fee' => 'decimal:2', 'commission_percent' => 'decimal:2', 'start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean', 'capacity' => 'integer', 'day' => 'integer'];

    /** First day of a new teacher, fee or commission % (Y-m-d; not saved here, see ClassTermChange). */
    public ?string $changeFrom = null;

    /** False until the database update has run. */
    public static function ready(): bool
    {
        static $ready;

        return $ready ??= \Illuminate\Support\Facades\Schema::hasTable('secondary_enrolments')
            && \Illuminate\Support\Facades\Schema::hasColumn('secondary_classes', 'commission_percent');
    }

    protected static function booted(): void
    {
        // A change of fee or dates reaches the unpaid bills of the students in it.
        $refresh = fn (SecondaryClass $class) => $class->enrolments()->allBranches()->with('student')->get()
            ->each(fn ($e) => $e->student && \App\Support\BillRefresh::student($e->student));
        static::updating(fn (SecondaryClass $c) => ClassScheduleChange::remember($c));
        static::updating(fn (SecondaryClass $c) => ClassTermChange::remember($c));
        static::saved(fn ($c) => $c->wasRecentlyCreated || ! $c->wasChanged(['monthly_fee', 'start_date', 'end_date', 'is_active', 'day']) ? null : $refresh($c));
        // Each place is ended with its own delete, so the bills follow.
        static::deleting(fn (SecondaryClass $c) => $c->enrolments()->allBranches()->get()->each->delete());
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id')->withoutGlobalScope(Scopes\BranchScope::class);
    }

    public function enrolments()
    {
        return $this->hasMany(SecondaryEnrolment::class);
    }

    /** Enrolments that still hold a seat after $date (a place stopped today frees its seat now). */
    public function seatsQuery(?CarbonInterface $date = null)
    {
        $d = ($date ?? today())->toDateString();

        return $this->enrolments()->allBranches()->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', $d));
    }

    public function taken(?CarbonInterface $date = null): int
    {
        return $this->seatsQuery($date)->count();
    }

    public function isFull(?CarbonInterface $date = null): bool
    {
        return $this->taken($date) >= $this->capacity;
    }

    /** Students in the class on a date. */
    public function studentsOn(CarbonInterface $date): Collection
    {
        $d = $date->toDateString();

        return $this->enrolments()->allBranches()->with('student')->whereDate('start_date', '<=', $d)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $d))->get()
            ->pluck('student')->filter()->sortBy('name')->values();
    }

    public function scopeRunning($query, ?CarbonInterface $date = null)
    {
        $d = ($date ?? today())->toDateString();

        return $query->where('is_active', true)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $d));
    }

    /** Commission for one attended student in one lesson: fee / lessons a month x commission %. */
    public function commissionPerStudent(): float
    {
        return round(\App\Support\Commission::lessonPrice($this) * (float) $this->commission_percent / 100, 2);
    }

    public function levelName(): string
    {
        return self::LEVELS[$this->level][0] ?? $this->level;
    }

    public function dayName(): string
    {
        return __(OneToOneClass::DAYS[$this->day] ?? '');
    }

    public function timeRange(): string
    {
        return substr($this->start_time, 0, 5).' – '.substr($this->end_time, 0, 5);
    }

    /** "Maths · Form 1 · Monday 16:00 – 18:00" */
    public function label(): string
    {
        return $this->subject.' · '.$this->levelName().' · '.$this->dayName().' '.$this->timeRange();
    }

    /**
     * Where the student is already at this class's time: other secondary classes and 1-to-1 classes.
     *
     * @return string[]
     */
    public function clashesForStudent(int $studentId): array
    {
        return \App\Support\ClassClash::forStudent($studentId, [(int) $this->day], (string) $this->start_time, (string) $this->end_time, $this->exists ? $this : null);
    }

    /** Other classes (1-to-1 or secondary) the teacher has at an overlapping time. */
    public function clashesForTeacher(): array
    {
        return \App\Support\ClassClash::forTeacher($this->teacher_id, [(int) $this->day], (string) $this->start_time, (string) $this->end_time, $this->exists ? $this : null);
    }

    /**
     * Time clash warnings for this class: its teacher and the given students, each line starting with the name.
     * None for a class that is switched off or over.
     */
    public function clashLines(iterable $studentIds = []): array
    {
        if (! $this->is_active || ($this->end_date && $this->end_date->lt(today()))) {
            return [];
        }
        $teacher = \App\Models\User::allBranches()->find($this->teacher_id);
        $lines = array_map(fn ($l) => $teacher?->name.': '.$l, $this->clashesForTeacher());
        foreach (Student::allBranches()->whereIn('id', collect($studentIds)->all())->orderBy('name')->get() as $s) {
            foreach ($this->clashesForStudent($s->id) as $l) {
                $lines[] = $s->name.': '.$l;
            }
        }

        return $lines;
    }

    /** End time: 2 hours after the start. */
    public static function endOf(string $start): string
    {
        return Carbon::createFromFormat('H:i', substr($start, 0, 5))->addHours(self::HOURS)->format('H:i');
    }
}
