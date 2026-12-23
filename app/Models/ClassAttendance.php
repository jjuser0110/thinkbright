<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;

/** Whether a student came to one class session (a 1-to-1 class on a date). */
class ClassAttendance extends Model
{
    use Concerns\BelongsToBranch;

    /**
     * Status => English label. "Cancelled" means the lesson did not happen (not charged; in the
     * attendance rate it counts as missed unless it is made up, see tally()). Old "late" marks (no longer offered) count as attended.
     */
    public const STATUSES = ['present' => 'Attended', 'absent' => 'Absent', 'leave' => 'On leave', 'cancelled' => 'Cancelled'];

    /** Badge / button colour of each status. */
    public const COLORS = ['present' => 'success', 'late' => 'info', 'absent' => 'danger', 'leave' => 'secondary', 'cancelled' => 'warning'];

    public const ATTENDED = ['present', 'late'];

    protected $fillable = ['attendable_type', 'attendable_id', 'date', 'student_id', 'status', 'note', 'marked_by'];

    protected $casts = ['date' => 'date'];

    public function attendable()
    {
        return $this->morphTo()->withoutGlobalScope(BranchScope::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class);
    }

    public function markedBy()
    {
        return $this->belongsTo(User::class, 'marked_by')->withoutGlobalScope(BranchScope::class);
    }

    /** Attendance belongs to the branch of its class. */
    public function inheritedBranchId(): ?int
    {
        $class = $this->attendable_type;

        return $class && $this->attendable_id
            ? $class::allBranches()->whereKey($this->attendable_id)->value('branch_id')
            : null;
    }

    /** Attended sessions out of marked sessions, as a percentage (null when nothing is marked). */
    public static function rate(int $attended, int $marked): ?int
    {
        return $marked > 0 ? (int) round($attended * 100 / $marked) : null;
    }

    /** Rate from a list of marks (see tally()). */
    public static function rateOf($marks): ?int
    {
        $t = self::tally($marks);

        return self::rate($t['attended'], $t['counted']);
    }

    /**
     * Counts for the attendance rate. A Cancelled lesson counts as missed, unless it has a make-up:
     * - 1-to-1 make-up on another day: its result counts (attended, or missed); not marked yet = left out.
     * - 1-to-1 cover, secondary cover / whole-class make-up / joining another class: left out, the
     *   make-up lesson has its own mark.
     * "No make-up" (or nothing arranged yet) = missed.
     *
     * @return array{attended: int, counted: int, cancelled_missed: int, made_up: int}
     */
    public static function tally($marks): array
    {
        $marks = collect($marks);
        $out = ['attended' => 0, 'counted' => 0, 'cancelled_missed' => 0, 'made_up' => 0];
        $cancelled = $marks->where('status', 'cancelled');
        $oneMakeups = $secMakeups = collect();
        if ($ids = $cancelled->where('attendable_type', OneToOneClass::class)->pluck('attendable_id')->unique()->values()->all()) {
            $oneMakeups = MakeupLesson::allBranches()->whereIn('one_to_one_class_id', $ids)->get()
                ->keyBy(fn ($m) => $m->one_to_one_class_id.'|'.$m->student_id.'|'.$m->missed_date->toDateString());
        }
        if (SecondaryMakeup::ready() && ($ids = $cancelled->where('attendable_type', SecondaryClass::class)->pluck('attendable_id')->unique()->values()->all())) {
            $secMakeups = SecondaryMakeup::allBranches()->whereIn('secondary_class_id', $ids)->whereIn('plan', ['cover', 'makeup', 'join'])->get();
        }

        foreach ($marks as $mark) {
            $status = $mark->status;
            if ($status !== 'cancelled') {
                $out['counted']++;
                $out['attended'] += in_array($status, self::ATTENDED, true) ? 1 : 0;
                continue;
            }
            $day = $mark->date->toDateString();
            if ($mark->attendable_type === OneToOneClass::class) {
                $m = $oneMakeups->get($mark->attendable_id.'|'.$mark->student_id.'|'.$day);
                if ($m && $m->plan === 'makeup' && $m->attendance === 'present') {
                    $out['counted']++;
                    $out['attended']++;
                    $out['made_up']++;
                    continue;
                }
                if ($m && in_array($m->plan, ['makeup', 'cover'], true) && in_array($m->status, ['scheduled', 'done'], true)) {
                    $out['made_up']++;
                    continue; // make-up still to come, or the cover lesson has its own mark
                }
            } elseif ($secMakeups->contains(fn ($m) => (int) $m->secondary_class_id === (int) $mark->attendable_id
                && $m->missed_date->toDateString() === $day
                && ($m->student_id === null || (int) $m->student_id === (int) $mark->student_id))) {
                $out['made_up']++;
                continue; // the make-up lesson has its own mark
            }
            $out['counted']++;
            $out['cancelled_missed']++;
        }

        return $out;
    }
}
