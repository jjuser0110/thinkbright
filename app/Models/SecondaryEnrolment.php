<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A student's place in a secondary class, from start_date until end_date (open = still in it). */
class SecondaryEnrolment extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['secondary_class_id', 'student_id', 'start_date', 'end_date'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    protected static function booted(): void
    {
        $refresh = fn (SecondaryEnrolment $e) => ($s = Student::allBranches()->find($e->student_id)) ? \App\Support\BillRefresh::student($s) : null;
        static::saved($refresh);
        static::deleted($refresh);
    }

    /** It belongs to the class's branch. */
    public function inheritedBranchId(): ?int
    {
        return $this->secondary_class_id ? SecondaryClass::allBranches()->whereKey($this->secondary_class_id)->value('branch_id') : null;
    }

    public function secondaryClass()
    {
        return $this->belongsTo(SecondaryClass::class)->withoutGlobalScope(Scopes\BranchScope::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(Scopes\BranchScope::class);
    }

    /** Running for at least part of the month. */
    public function scopeInMonth($query, int $year, int $month)
    {
        $first = \Carbon\Carbon::create($year, $month, 1);

        return $query->whereDate('start_date', '<=', $first->copy()->endOfMonth())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $first));
    }
}
