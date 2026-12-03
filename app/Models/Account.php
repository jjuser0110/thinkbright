<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{
    use Concerns\BelongsToBranch;
    use HasFactory;
	use SoftDeletes;
	protected $fillable = [
        'student_id',
        'account_month_id',
        'tuition',
        'tuition_extra',
        'one_to_one',
        'food',
        'transport',
        'transport_extra',
        'deposit',
        'material',
        'registration',
        'extra',
        'extra_2',
        'total',
        'paid',
        'sent',
        'remarks',
        'receipt_no',
    ];

    public function month()
    {
        return $this->belongsTo('App\Models\AccountMonth','account_month_id');
    }

    public function student()
    {
        // Old bills still show the student after they move to another branch.
        return $this->belongsTo('App\Models\Student')->withoutGlobalScope(\App\Models\Scopes\BranchScope::class);
    }

    /** A bill belongs to the branch of its billing month. */
    public function inheritedBranchId(): ?int
    {
        return $this->account_month_id
            ? AccountMonth::allBranches()->whereKey($this->account_month_id)->value('branch_id')
            : null;
    }

    public function print_records()
    {
        return $this->hasMany('App\Models\PrintRecord');
    }

    public function print_record()
    {
        return $this->hasOne('App\Models\PrintRecord')->latest();
    }
}
