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

    protected $casts = ['leave_days_used' => 'array'];
	protected $fillable = [
        'student_id',
        'account_month_id',
        'tuition',
        'tuition_extra',
        'one_to_one',
        'secondary',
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
        'paid_bank_account_id',
        'paid_method',
        'paid_ref',
        'sent',
        'remarks',
        'receipt_no',
    ];

    /** How a bill can be paid. */
    public const METHODS = ['transfer' => 'Bank transfer', 'duitnow' => 'DuitNow / QR', 'cash' => 'Cash', 'cheque' => 'Cheque'];

    public function paidInto()
    {
        return $this->belongsTo(BankAccount::class, 'paid_bank_account_id')->withoutGlobalScopes();
    }

    /** "Maybank Centre · Bank transfer" or "Cash". */
    public function paidIntoLabel(): ?string
    {
        if (! $this->paid) {
            return null;
        }
        $where = $this->paidInto ? trim(($this->paidInto->bank?->name ?? '').' '.$this->paidInto->account_name) : null;
        $how = $this->paid_method ? __(self::METHODS[$this->paid_method] ?? $this->paid_method) : null;

        return implode(' · ', array_filter([$where, $how])) ?: null;
    }

    /** Short form for the bill table: the account name, or "Cash". */
    public function paidIntoShort(): ?string
    {
        if (! $this->paid || (! $this->paidInto && ! $this->paid_method)) {
            return null;
        }

        return $this->paidInto?->account_name ?: __('Cash');
    }

    protected static function booted(): void
    {
        // Parents with a login are told when their bill is sent and when it is paid.
        static::updated(fn (Account $account) => \App\Support\ParentNotifier::billChanged($account));
    }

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
