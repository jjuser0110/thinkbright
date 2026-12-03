<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends Model
{
    use Concerns\BelongsToBranch;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'date',
        'bank_account_id',
        'type',
        'description',
        'amount',
        'remarks'
    ];

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** A transaction belongs to the branch of its bank account. */
    public function inheritedBranchId(): ?int
    {
        return $this->bank_account_id ? BankAccount::allBranches()->whereKey($this->bank_account_id)->value('branch_id') : null;
    }
}
