<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;

/** Whether a daycare student came on a day. Billing counts the "present" days. */
class DaycareAttendance extends Model
{
    use Concerns\BelongsToBranch;

    public const STATUSES = ['present' => 'Attended', 'absent' => 'Absent', 'leave' => 'On leave'];

    protected $fillable = ['student_id', 'date', 'status', 'note', 'marked_by'];

    protected $casts = ['date' => 'date'];

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class);
    }

    public function markedBy()
    {
        return $this->belongsTo(User::class, 'marked_by')->withoutGlobalScope(BranchScope::class);
    }

    /** Attendance belongs to the student's branch. */
    public function inheritedBranchId(): ?int
    {
        return $this->student_id ? Student::allBranches()->whereKey($this->student_id)->value('branch_id') : null;
    }

    /**
     * Days present per student in a month, and whether anything was marked that month at all.
     *
     * @return array{marked: bool, days: \Illuminate\Support\Collection}  days: student_id => count
     */
    public static function presentDays(int $year, int $month, ?array $studentIds = null): array
    {
        $query = self::allBranches()->whereYear('date', $year)->whereMonth('date', $month)
            ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds));

        return [
            'marked' => (clone $query)->exists(),
            'days' => (clone $query)->where('status', 'present')->groupBy('student_id')
                ->selectRaw('student_id, count(*) as days')->pluck('days', 'student_id')->map(fn ($d) => (int) $d),
        ];
    }
}
