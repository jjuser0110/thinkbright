<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Salary extends Model
{
    use Concerns\BelongsToBranch;
    use HasFactory;
	use SoftDeletes;
	protected $fillable = [
        'user_id',
        'payment_date',
        'basic',
        'overtime',
        'commission',
        'handling_commission',
        'allowances',
        'extra',
        'gross_pay',
        'epf',
        'socso',
        'advance',
        'income_tax',
        'total_deduction',
        'reimbursement',
        'total_additions',
        'net_pay',
        'employer_epf',
        'employer_socso',
        'employer_s_p',
        'total_contribution',
        'employer_total_paid',  
        'remarks', 
        'month', 
        'year', 
        'year_month', 
        'employee_s_p'
    ];

    
    
    protected $casts = ['paid_at' => 'datetime'];

    /** Work out the totals from the amounts (gross, deductions, additions, net, employer cost). */
    public function fillTotals(): static
    {
        $n = fn (string $k) => (float) ($this->{$k} ?? 0);
        $this->gross_pay = round($n('basic') + $n('overtime') + $n('commission') + $n('handling_commission') + $n('allowances'), 2);
        $this->total_deduction = round($n('epf') + $n('socso') + $n('employee_s_p') + $n('advance') + $n('income_tax'), 2);
        $this->total_additions = round($n('reimbursement') + $n('extra'), 2);
        $this->net_pay = round($this->gross_pay - $this->total_deduction + $this->total_additions, 2);
        $this->total_contribution = round($n('employer_epf') + $n('employer_socso') + $n('employer_s_p'), 2);
        // Everything the company pays out: bonus and claims too (they are in the net pay).
        $this->employer_total_paid = round($this->gross_pay + $this->total_additions + $this->total_contribution, 2);

        return $this;
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function user()
    {
        return $this->belongsTo('App\Models\User','user_id')->withoutGlobalScope(\App\Models\Scopes\BranchScope::class);
    }

    /** A salary is paid by the branch the staff member works in. */
    public function inheritedBranchId(): ?int
    {
        return $this->user_id ? User::allBranches()->whereKey($this->user_id)->value('branch_id') : null;
    }
}
