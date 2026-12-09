<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LunchDay extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['date', 'student_ids', 'teacher_ids', 'extra_sets', 'price_per_set', 'items', 'total', 'note', 'is_auto'];

    protected $casts = ['date' => 'date', 'student_ids' => 'array', 'teacher_ids' => 'array', 'items' => 'array', 'is_auto' => 'boolean'];

    public function sets(): int
    {
        return count($this->student_ids ?? []) + count($this->teacher_ids ?? []) + (int) $this->extra_sets;
    }

    /** What was bought: the saved lines, or (older days) one "Lunch" line of sets x price. */
    public function lines(): array
    {
        return $this->items ?: [['name' => __('Lunch'), 'sets' => $this->sets(), 'price' => (float) $this->price_per_set]];
    }

    public function boughtSets(): int
    {
        return (int) array_sum(array_column($this->lines(), 'sets'));
    }

    /** "Economy rice 20, Chicken rice 10" */
    public function linesText(): string
    {
        return implode(', ', array_map(fn ($l) => $l['name'].' '.$l['sets'], $this->lines()));
    }

    public static function pricePerSet(): float
    {
        return (float) Setting::get('lunch_price_per_set', 5);
    }
}
