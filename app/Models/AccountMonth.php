<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AccountMonth extends Model
{
    use Concerns\BelongsToBranch;
    use HasFactory;
	use SoftDeletes;
	protected $fillable = [
        'month',
        'year',
        'is_active',
    ];
    
    public function accounts()
    {
        return $this->hasMany('App\Models\Account');
    }

    /** One calendar month (saved as "01" or "1"). */
    public function scopePeriod($query, int $year, int $month)
    {
        return $query->where('year', $year)->whereIn('month', [sprintf('%02d', $month), (string) $month]);
    }

    public function getMonthNameAttribute(){
        return date("F", mktime(0, 0, 0, $this->month, 10));
    }
}
