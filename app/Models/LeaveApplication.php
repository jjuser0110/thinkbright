<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;

class LeaveApplication extends Model
{
    use Concerns\BelongsToBranch;
    public const TYPES = ['annual' => 'Annual leave', 'sick' => 'Sick leave'];

    /** A half day: before or from NOON_ENDS. */
    public const HALVES = ['am' => 'Morning (before 1 pm)', 'pm' => 'Afternoon (from 1 pm)'];

    public const NOON_ENDS = '13:00';

    protected $fillable = [
        'user_id', 'type', 'start_date', 'end_date', 'days', 'half', 'reason', 'mc_path',
        'status', 'approved_by', 'approved_at', 'admin_remarks',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'approved_at' => 'datetime',
        'days' => 'decimal:1',
    ];

    public function user()
    {
        return $this->belongsTo(User::class)->withoutGlobalScope(\App\Models\Scopes\BranchScope::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by')->withoutGlobalScope(\App\Models\Scopes\BranchScope::class);
    }

    /** Leave is handled by the admin of the staff member's branch. */
    public function inheritedBranchId(): ?int
    {
        return $this->user_id ? User::allBranches()->whereKey($this->user_id)->value('branch_id') : null;
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** False until the database update has run. */
    public static function knowsHalves(): bool
    {
        static $has;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('leave_applications', 'half');
    }

    /** True when a lesson at that date and time falls in this leave (a half day: only in that half). */
    public function coversLesson(CarbonInterface $date, ?string $start, ?string $end): bool
    {
        if (! $date->betweenIncluded($this->start_date, $this->end_date)) {
            return false;
        }

        return match ($this->half) {
            'am' => substr((string) $start, 0, 5) < self::NOON_ENDS,
            'pm' => substr((string) $end, 0, 5) > self::NOON_ENDS,
            default => true,
        };
    }

    /** The teacher's 1-to-1 lessons that fall in this leave: [['date' => , 'class' => ], ...]. */
    public function oneToOneLessons(?CarbonInterface $from = null): array
    {
        return array_values(array_filter(MakeupLesson::lessonsDuring($this->user_id, $from ? $this->start_date->max($from) : $this->start_date, $this->end_date),
            fn ($l) => $this->coversLesson($l['date'], $l['class']->start_time, $l['class']->end_time)));
    }

    /** True when the teacher is on approved leave at that date and time. */
    public static function teacherAway(int $teacherId, CarbonInterface $date, ?string $start, ?string $end): bool
    {
        return self::allBranches()->where('user_id', $teacherId)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->get()
            ->contains(fn ($l) => $l->coversLesson($date, $start, $end));
    }

    /** Make-up and cover lessons (1-to-1 and secondary) booked with this teacher during the leave, not taught yet. */
    public function bookedMakeups(): \Illuminate\Support\Collection
    {
        $of = fn ($q) => $q->where('teacher_id', $this->user_id)->where('status', 'scheduled')->whereIn('plan', ['makeup', 'cover'])
            ->whereDate('makeup_date', '>=', $this->start_date)->whereDate('makeup_date', '<=', $this->end_date);

        return $of(MakeupLesson::allBranches()->with(['oneToOneClass', 'student']))->get()->toBase()
            ->concat(SecondaryMakeup::ready() ? $of(SecondaryMakeup::allBranches()->with('secondaryClass'))->get()
                ->reject(fn ($m) => ClassAttendance::allBranches()->where('attendable_type', SecondaryClass::class)->where('attendable_id', $m->secondary_class_id)
                    ->whereDate('date', $m->makeup_date)->exists()) : [])
            ->filter(fn ($m) => $this->coversLesson($m->makeup_date, $m->start_time, $m->end_time))->sortBy('makeup_date')->values();
    }

    /** The leave is approved: those lessons need another teacher or day. Returns how many went back to "To arrange". */
    public function releaseMakeups(): int
    {
        return $this->bookedMakeups()->each(fn ($m) => $m->backToArrange(__(':name is on leave on :date: arrange again.',
            ['name' => $this->user?->name, 'date' => $m->makeup_date->format('d M')])))->count();
    }

    public function dateRange(): string
    {
        return $this->start_date->equalTo($this->end_date)
            ? $this->start_date->format('d M Y').($this->half ? ' · '.__(self::HALVES[$this->half]) : '')
            : $this->start_date->format('d M').' – '.$this->end_date->format('d M Y');
    }

    /** Days of leave the dates use: Monday to Friday, and a Saturday or Sunday the teacher has a class on. */
    public static function daysFor(User $user, CarbonInterface $start, CarbonInterface $end): int
    {
        $classes = self::classesOf($user);

        return collect(CarbonPeriod::create($start, $end))->filter(fn ($d) => ! $d->isWeekend()
            || $classes->contains(fn ($c) => \App\Support\ClassSessions::meetsOn($c, $d)))->count();
    }

    /** Weekend days (6, 7) the teacher has a class on now, for the preview on the form. */
    public static function weekendDays(User $user): array
    {
        return self::classesOf($user)->filter(fn ($c) => ! $c->end_date || $c->end_date->gte(today()))
            ->map(fn ($c) => (int) $c->day)->filter(fn ($d) => $d > 5)->unique()->values()->all();
    }

    private static function classesOf(User $user): \Illuminate\Support\Collection
    {
        return OneToOneClass::allBranches()->where('teacher_id', $user->id)->where('is_active', true)->get()
            ->concat(SecondaryClass::ready() ? SecondaryClass::allBranches()->where('teacher_id', $user->id)->where('is_active', true)->get() : []);
    }
}
