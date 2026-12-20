<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** History of students and staff moved from one branch to another. */
class BranchTransfer extends Model
{
    protected $fillable = ['transferable_type', 'transferable_id', 'from_branch_id', 'to_branch_id', 'transferred_by', 'note'];

    public function transferable()
    {
        // Show people whichever branch they are in now (lazy and eager loading).
        $unscoped = fn ($query) => $query->withoutGlobalScope(BranchScope::class)->withTrashed();

        return $this->morphTo()->withoutGlobalScope(BranchScope::class)
            ->constrain([Student::class => $unscoped, User::class => fn ($query) => $query->withoutGlobalScope(BranchScope::class)]);
    }

    public function fromBranch()
    {
        return $this->belongsTo(Branch::class, 'from_branch_id')->withTrashed();
    }

    public function toBranch()
    {
        return $this->belongsTo(Branch::class, 'to_branch_id')->withTrashed();
    }

    public function transferredBy()
    {
        return $this->belongsTo(User::class, 'transferred_by')->withoutGlobalScope(BranchScope::class);
    }

    /**
     * Move a student or a staff member to another branch and keep a history row.
     * - Student: their running and future 1-to-1 classes move too. Old bills stay with the old branch.
     * - Staff: their pending leave moves too, so the new branch admin can approve it.
     *   Salaries and approved leave stay with the old branch.
     * Returns null when nothing changed (same branch, or not a teacher: an admin's branches are set on the Admins page).
     */
    public static function move(Student|User $person, Branch $to, ?string $note = null): ?self
    {
        if ((int) $person->branch_id === $to->id || ($person instanceof User && ! $person->isTeacher())) {
            return null;
        }

        return DB::transaction(function () use ($person, $to, $note) {
            $from = $person->branch_id;
            $person->branch_id = $to->id;
            $person->save();

            if ($person instanceof Student) {
                OneToOneClass::allBranches()->where('student_id', $person->id)
                    ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', now()))
                    ->update(['branch_id' => $to->id]);
            } else {
                LeaveApplication::allBranches()->where('user_id', $person->id)->where('status', 'pending')
                    ->update(['branch_id' => $to->id]);
            }

            return self::create([
                'transferable_type' => $person->getMorphClass(),
                'transferable_id' => $person->id,
                'from_branch_id' => $from,
                'to_branch_id' => $to->id,
                'transferred_by' => auth()->id(),
                'note' => $note,
            ]);
        });
    }
}
