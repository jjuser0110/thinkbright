<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Leave a parent applies for their child. Applying marks the child "On leave" in attendance
 * (1-to-1 lessons and daycare) on those days, so the lessons go to the make-up list.
 */
class StudentLeave extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['student_id', 'start_date', 'end_date', 'reason', 'applied_by'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class);
    }

    public function appliedBy()
    {
        return $this->belongsTo(User::class, 'applied_by')->withoutGlobalScope(BranchScope::class);
    }

    public function inheritedBranchId(): ?int
    {
        return $this->student_id ? Student::allBranches()->whereKey($this->student_id)->value('branch_id') : null;
    }

    public function dateRange(): string
    {
        return $this->start_date->equalTo($this->end_date)
            ? $this->start_date->format('d M Y')
            : $this->start_date->format('d M').' – '.$this->end_date->format('d M Y');
    }

    /** Mark the child On leave on each day of this leave. Days already marked are left alone. */
    public function markAttendance(): void
    {
        $student = Student::allBranches()->findOrFail($this->student_id);
        $classes = OneToOneClass::allBranches()->where('student_id', $student->id)->where('is_active', true)->get();
        $note = __('Leave from parent').': '.$this->reason;

        DB::transaction(function () use ($student, $classes, $note) {
            foreach (CarbonPeriod::create($this->start_date, $this->end_date) as $day) {
                foreach ($classes as $class) {
                    if ((int) $class->day !== $day->dayOfWeekIso) continue;
                    if ($class->start_date && $class->start_date->gt($day)) continue;
                    if ($class->end_date && $class->end_date->lt($day)) continue;
                    $row = ClassAttendance::allBranches()->firstOrNew(['attendable_type' => OneToOneClass::class,
                        'attendable_id' => $class->id, 'date' => $day->toDateString(), 'student_id' => $student->id]);
                    if (! $row->exists) {
                        $row->fill(['status' => 'leave', 'note' => $note, 'marked_by' => $this->applied_by])->save();
                    }
                }
                if ($student->daycare && $day->isWeekday()) {
                    $row = DaycareAttendance::allBranches()->firstOrNew(['student_id' => $student->id, 'date' => $day->toDateString()]);
                    if (! $row->exists) {
                        $row->fill(['status' => 'leave', 'note' => $note, 'marked_by' => $this->applied_by])->save();
                    }
                }
            }
        });
    }

    /** Undo markAttendance(): remove the On leave marks this leave made. */
    public function unmarkAttendance(): void
    {
        foreach ([ClassAttendance::class, DaycareAttendance::class] as $model) {
            $model::allBranches()->where('student_id', $this->student_id)->where('status', 'leave')
                ->where('marked_by', $this->applied_by)
                ->whereDate('date', '>=', $this->start_date)->whereDate('date', '<=', $this->end_date)->delete();
        }
    }
}
