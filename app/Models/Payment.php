<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use Concerns\BelongsToBranch;
    use HasFactory;
	use SoftDeletes;
	protected $fillable = [
        'month',
        'year',
        'title',
        'description',
        'amount',
        'category',
    ];

    /** Expense categories for monthly reporting. */
    public const CATEGORIES = [
        'salary' => 'Teacher salaries',
        'lunch' => 'Lunch',
        'transport' => 'Transport',
        'driver' => 'Driver',
        'rent' => 'Rent',
        'utilities' => 'Utilities',
        'supplies' => 'Supplies',
        'other' => 'Other',
    ];

    public function categoryLabel(): string
    {
        return __(self::CATEGORIES[$this->category] ?? $this->category ?? 'Other');
    }

    /** The record that created this expense automatically (salary, lunch day...), if any. */
    public function source()
    {
        return $this->morphTo();
    }

    
    public function getMonthNameAttribute(){
        return date("F", mktime(0, 0, 0, $this->month, 10));
    }
}
