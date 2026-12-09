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
        'lunch' => 'Lunch',
        'transport' => 'Transport',
        'rent' => 'Rent',
        'water' => 'Water',
        'electricity' => 'Electricity',
        'internet' => 'Internet & phone',
        'stationery' => 'Stationery',
        'services' => 'Services & repairs',
        'other' => 'Other',
    ];

    /** Older categories, still shown on old records but no longer offered. */
    public const OLD_CATEGORIES = ['salary' => 'Teacher salaries', 'utilities' => 'Utilities', 'supplies' => 'Supplies', 'driver' => 'Transport'];

    /** Tabs on the Expenses page: tab => categories (old ones included). */
    public const TABS = [
        'salary' => ['Salary', ['salary']],
        'lunch' => ['Lunch', ['lunch']],
        'transport' => ['Transport', ['transport', 'driver']],
        'bills' => ['Rent & bills', ['rent', 'water', 'electricity', 'internet', 'utilities']],
        'other' => ['Other', ['stationery', 'services', 'other', 'supplies']],
    ];

    public function tab(): string
    {
        foreach (self::TABS as $tab => [, $categories]) {
            if (in_array($this->category, $categories, true)) {
                return $tab;
            }
        }

        return 'other';
    }

    /** Made automatically (salary paid, lunch day saved): change it on its own page. */
    public function isAuto(): bool
    {
        return $this->source_type !== null;
    }

    /** [label, url] of the page an automatic expense comes from. */
    public function sourcePage(): ?array
    {
        return match ($this->source_type) {
            Salary::class => [__('Salary'), route('salary.pay', $this->source_id)],
            LunchDay::class => [__('Lunch'), ($d = LunchDay::find($this->source_id)) ? route('lunch.index', ['date' => $d->date->toDateString()]) : route('lunch.index')],
            default => null,
        };
    }

    public function categoryLabel(): string
    {
        return __(self::CATEGORIES[$this->category] ?? self::OLD_CATEGORIES[$this->category] ?? $this->category ?? 'Other');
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
