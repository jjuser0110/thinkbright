<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LunchDay extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['date', 'student_ids', 'teacher_ids', 'extra_sets', 'price_per_set', 'total', 'note'];

    protected $casts = ['date' => 'date', 'student_ids' => 'array', 'teacher_ids' => 'array'];

    public function sets(): int
    {
        return count($this->student_ids ?? []) + count($this->teacher_ids ?? []) + (int) $this->extra_sets;
    }

    public static function pricePerSet(): float
    {
        return (float) Setting::get('lunch_price_per_set', 5);
    }
}
