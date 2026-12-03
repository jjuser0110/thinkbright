<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'code', 'address', 'phone', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function users()
    {
        return $this->hasMany(User::class)->allBranches();
    }

    public function students()
    {
        return $this->hasMany(Student::class)->allBranches();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function label(): string
    {
        return $this->code ? "{$this->name} ({$this->code})" : $this->name;
    }

    /** Branches for drop-down lists: active ones, plus the given one even if inactive. */
    public static function options(?int $includeId = null)
    {
        return static::where(fn ($q) => $q->where('is_active', true)->when($includeId, fn ($w) => $w->orWhere('id', $includeId)))
            ->orderBy('name')->get();
    }
}
