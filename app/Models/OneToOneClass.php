<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class OneToOneClass extends Model
{
    use Concerns\BelongsToBranch;

    protected static function booted(): void
    {
        // The student's unpaid bills (this month and later) follow their classes.
        $refresh = function (OneToOneClass $class) {
            if ($student = Student::allBranches()->find($class->student_id)) {
                \App\Support\BillRefresh::student($student);
            }
        };
        static::updating(fn (OneToOneClass $class) => ClassScheduleChange::remember($class));
        static::updating(fn (OneToOneClass $class) => ClassTermChange::remember($class));
        static::saved($refresh);
        static::deleted($refresh);
    }

    /** First day of a new teacher, fee or commission % (Y-m-d; not saved here, see ClassTermChange). */
    public ?string $changeFrom = null;

    /** ISO weekday number => English name. */
    /** Malaysian primary school (KSSR) subjects: short name used on bills => full name. */
    public const SUBJECTS = [
        'BM' => 'Bahasa Melayu',
        'BI' => 'Bahasa Inggeris (English)',
        'BC' => 'Bahasa Cina',
        'BT' => 'Bahasa Tamil',
        'Maths' => 'Matematik',
        'Science' => 'Sains',
        'Sejarah' => 'Sejarah',
        'Moral' => 'Pendidikan Moral',
        'P. Islam' => 'Pendidikan Islam',
        'RBT' => 'Reka Bentuk dan Teknologi',
        'B. Arab' => 'Bahasa Arab',
    ];

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    protected $fillable = [
        'student_id', 'teacher_id', 'subject', 'day', 'start_time', 'end_time',
        'monthly_fee', 'commission_percent', 'start_date', 'end_date', 'is_active', 'remarks',
    ];

    protected $casts = [
        'monthly_fee' => 'decimal:2',
        'commission_percent' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(\App\Models\Scopes\BranchScope::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id')->withoutGlobalScope(\App\Models\Scopes\BranchScope::class);
    }

    /** A class belongs to the student's branch (that is where it is billed). */
    public function inheritedBranchId(): ?int
    {
        return $this->student_id ? Student::allBranches()->whereKey($this->student_id)->value('branch_id') : null;
    }

    /** Active and running on the given date (today by default). */
    public function scopeCurrentlyActive($query, ?CarbonInterface $date = null)
    {
        $date = ($date ?? now())->toDateString();

        return $query->where('is_active', true)
            ->whereDate('start_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date));
    }

    /** Active and running for at least part of the given month. */
    public function scopeActiveInMonth($query, int $year, int $month)
    {
        $first = Carbon::create($year, $month, 1)->startOfDay();
        $last = $first->copy()->endOfMonth();

        return $query->where('is_active', true)
            ->whereDate('start_date', '<=', $last)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $first));
    }

    public function commissionAmount(): float
    {
        return round((float) $this->monthly_fee * (float) $this->commission_percent / 100, 2);
    }

    public function dayName(): string
    {
        return __(self::DAYS[$this->day] ?? '');
    }

    public function timeRange(): string
    {
        return substr($this->start_time, 0, 5).' – '.substr($this->end_time, 0, 5);
    }

    /**
     * Upcoming sessions generated from the weekly slots of the given classes.
     *
     * @return Collection<int, array{date: Carbon, class: self}>
     */
    public static function upcomingSessions($classes, int $days = 7): Collection
    {
        $start = now()->startOfDay();
        $sessions = collect();

        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i);
            foreach ($classes as $class) {
                if (! in_array($date->dayOfWeekIso, \App\Support\ClassClash::daysOf($class), true)) continue;
                if ($class->start_date && $class->start_date->gt($date)) continue;
                if ($class->end_date && $class->end_date->lt($date)) continue;
                // Skip today's sessions that have already finished.
                if ($i === 0 && now()->format('H:i:s') > $class->end_time) continue;
                $sessions->push(['date' => $date, 'class' => $class]);
            }
        }

        // Lessons where a student is already marked On leave (e.g. a parent applied leave): the 1-to-1 student,
        // or the secondary students (named).
        $range = [$start->toDateString(), $start->copy()->addDays($days)->toDateString()];
        $leaveOf = fn (string $type) => $sessions->isEmpty() ? collect() : ClassAttendance::allBranches()->with('student')->where('attendable_type', $type)
            ->whereIn('attendable_id', $sessions->filter(fn ($s) => $s['class'] instanceof $type)->map(fn ($s) => $s['class']->id)->unique())
            ->where('status', 'leave')->whereBetween('date', $range)->get()->groupBy(fn ($a) => $a->attendable_id.':'.$a->date->toDateString());
        $leave = $leaveOf(self::class);
        $secLeave = $leaveOf(SecondaryClass::class);
        $sessions = $sessions->map(function ($s) use ($leave, $secLeave) {
            $key = $s['class']->id.':'.$s['date']->toDateString();
            if ($s['class'] instanceof SecondaryClass) {
                $names = $secLeave->get($key, collect())->map(fn ($a) => $a->student?->displayName())->filter()->values();

                return $s + ['leave' => null, 'leave_names' => $names];
            }

            return $s + ['leave' => $leave->get($key)?->first()];
        });

        return $sessions->sortBy(fn ($s) => $s['date']->format('Y-m-d').' '.$s['class']->start_time)->values();
    }
}
