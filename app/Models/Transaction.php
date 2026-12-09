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

    /** The record this money movement belongs to (salary, expense...), if any. */
    public function source()
    {
        return $this->morphTo();
    }

    /** [label, url] of the record this transaction pays for, or null. */
    public function sourceLink(): ?array
    {
        return match ($this->source_type) {
            Salary::class => [__('Salary payment'), route('salary.pay', $this->source_id)],
            Payment::class => [__('Expense'), route('payment.edit', $this->source_id)],
            ExtraReceived::class => [__('Other income'), route('extra_received.edit', $this->source_id)],
            Account::class => [__('Bill payment'), ($bill = Account::allBranches()->find($this->source_id)) ? route('account_month.edit', $bill->account_month_id).'#row-'.$bill->id : null],
            default => null,
        };
    }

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
