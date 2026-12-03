<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Models\Scopes\BranchScope;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Model;

/**
 * For models whose rows belong to one branch (table has a branch_id column).
 *
 * - Every query, and every {model} in a route, only finds rows of the user's branch.
 * - A new row gets its branch automatically: from its parent row when the model says so
 *   (inheritedBranchId), otherwise from BranchContext::forNewRecord().
 * - branch_id is never mass-assignable; move rows between branches on purpose only.
 *
 * Use it on any new table that belongs to a branch (e.g. classes, attendance).
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);

        static::creating(function (Model $model) {
            if ($model->branch_id || ! $model->needsBranch()) {
                return;
            }
            $model->branch_id = $model->inheritedBranchId() ?? BranchContext::forNewRecord();
        });
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /** Override to let some rows have no branch (e.g. the superadmin user). */
    public function needsBranch(): bool
    {
        return true;
    }

    /** Override to take the branch from a parent row (e.g. a bill from its billing month). */
    public function inheritedBranchId(): ?int
    {
        return null;
    }

    /** Ignore the user's branch filter. Use only in trusted code (reports, transfers). */
    public function scopeAllBranches($query)
    {
        return $query->withoutGlobalScope(BranchScope::class);
    }

    /** Rows of one given branch, ignoring the user's filter. The id must come from trusted code. */
    public function scopeOfBranch($query, int $branchId)
    {
        return $query->withoutGlobalScope(BranchScope::class)->where($this->qualifyColumn('branch_id'), $branchId);
    }
}
