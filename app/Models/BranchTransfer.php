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
     * - Student: their running and future 1-to-1 classes and pickups move too (the pickups need a driver of the
     *   new branch). Old bills stay with the old branch; with $moveBills the unpaid ones of this month and later
     *   go to the new branch. Leave and daycare marks from today on, and make-ups still to arrange or to come, move too.
     * - Staff: their pending leave moves too, so the new branch admin can approve it.
     *   Salaries and approved leave stay with the old branch.
     * Returns null when nothing changed (same branch, or not a teacher: an admin's branches are set on the Admins page).
     */
    public static function move(Student|User $person, Branch $to, ?string $note = null, bool $moveBills = false): ?self
    {
        if ((int) $person->branch_id === $to->id || ($person instanceof User && ! $person->isTeacher())) {
            return null;
        }

        return DB::transaction(function () use ($person, $to, $note, $moveBills) {
            $from = $person->branch_id;
            $person->branch_id = $to->id;
            $person->save();

            if ($person instanceof Student) {
                $classes = OneToOneClass::allBranches()->where('student_id', $person->id)
                    ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', now()))->pluck('id');
                OneToOneClass::allBranches()->whereIn('id', $classes)->update(['branch_id' => $to->id]);
                // The attendance of a class is found in the branch of the class.
                ClassAttendance::allBranches()->where('attendable_type', OneToOneClass::class)->whereIn('attendable_id', $classes)->update(['branch_id' => $to->id]);
                MakeupLesson::allBranches()->whereIn('one_to_one_class_id', $classes)->whereIn('status', ['waiting', 'scheduled'])->update(['branch_id' => $to->id]);
                StudentLeave::allBranches()->where('student_id', $person->id)->whereDate('end_date', '>=', today())->update(['branch_id' => $to->id]);
                DaycareAttendance::allBranches()->where('student_id', $person->id)->whereDate('date', '>=', today())->update(['branch_id' => $to->id]);
                self::movePickups($person, $to);
                if ($moveBills) {
                    self::moveUnpaidBills($person, $to);
                }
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

    /** Pickups from this week on go to the new branch, without the old branch's driver or teacher. */
    private static function movePickups(Student $student, Branch $to): void
    {
        $pickups = TransportAssignment::allBranches()->where('student_id', $student->id)
            ->where(fn ($q) => $q->whereNull('week_start')->orWhereDate('week_start', '>=', today()->startOfWeek()))->pluck('id');
        TransportAssignment::allBranches()->whereIn('id', $pickups)->update(['branch_id' => $to->id, 'driver_id' => null, 'teacher_id' => null]);
        TransportAdjustment::whereIn('transport_assignment_id', $pickups)->whereDate('date', '>=', today())->update(['driver_id' => null, 'teacher_id' => null]);
    }

    /** Unpaid bills of this month and later: onto the new branch's sheet of the same month (made if not there yet). */
    private static function moveUnpaidBills(Student $student, Branch $to): void
    {
        $bills = Account::allBranches()->with(['month' => fn ($q) => $q->withoutGlobalScope(BranchScope::class)])
            ->where('student_id', $student->id)->where('branch_id', '!=', $to->id)->whereNull('paid')->get()
            ->filter(fn ($a) => $a->month && ! \App\Support\BillRefresh::isPast($a->month));
        foreach ($bills as $bill) {
            $month = AccountMonth::ofBranch($to->id)->period((int) $bill->month->year, (int) $bill->month->month)->first();
            if (! $month) {
                $month = new AccountMonth(['month' => sprintf('%02d', $bill->month->month), 'year' => $bill->month->year, 'is_active' => 1]);
                $month->branch_id = $to->id;
                $month->save();
            }
            if (Account::allBranches()->where('account_month_id', $month->id)->where('student_id', $student->id)->exists()) {
                continue; // the new branch bills them already
            }
            $bill->account_month_id = $month->id;
            $bill->branch_id = $to->id;
            $bill->save();
        }
    }
}
