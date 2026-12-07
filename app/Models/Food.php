<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Food extends Model
{
    use Concerns\BelongsToBranch;
    use HasFactory;
	use SoftDeletes;
	protected $fillable = [
        'month',
        'year',
        'date_of_food',
        'item',
        'food_type_id',
        'quantity',
        'total',
    ];
    
    /** What was bought (old rows fall back to their food type). */
    public function itemName(): string
    {
        return $this->item ?? $this->food_type?->name ?? '';
    }

    public function food_type()
    {
        return $this->belongsTo('App\Models\FoodType','food_type_id');
    }
}
