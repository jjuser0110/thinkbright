<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;

/** Whether a student came to one class session (a 1-to-1 class on a date). */
class ClassAttendance extends Model
{
    use Concerns\BelongsToBranch;

    /**
     * Status => English label. "Cancelled" means the lesson did not happen (not charged, and
     * not counted in the attendance rate). Old "late" marks (no longer offered) count as attended.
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

    /** Rate from status counts; cancelled lessons are left out. */
    public static function rateOf($counts): ?int
    {
        $attended = ($counts['present'] ?? 0) + ($counts['late'] ?? 0);
        $marked = collect($counts)->sum() - ($counts['cancelled'] ?? 0);

        return self::rate($attended, $marked);
    }
}
