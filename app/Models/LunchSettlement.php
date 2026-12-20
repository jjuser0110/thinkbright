<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The caterer was paid for one branch's unpaid lunches up to a date (not an expense: the lunch days are). */
class LunchSettlement extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['up_to', 'amount', 'paid_on', 'bank_account_id', 'note'];

    protected $casts = ['up_to' => 'date', 'paid_on' => 'date', 'amount' => 'decimal:2'];

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class)->withoutGlobalScopes();
    }

    /** The lunch expenses it paid. */
    public function payments()
    {
        return $this->hasMany(Payment::class)->withoutGlobalScope(Scopes\BranchScope::class);
    }

    /** "YYYY-MM" of the last day it pays, to open the Expenses page there. */
    public function ym(): string
    {
        return $this->up_to->format('Y-m');
    }

    /** Where the money came from: the bank account, or Cash. */
    public function paidFrom(): string
    {
        return $this->bankAccount ? trim(($this->bankAccount->bank?->name ?? '').' '.$this->bankAccount->account_name) : __('Cash');
    }
}
