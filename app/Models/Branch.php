<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use SoftDeletes;

    /** Used when a branch has no display name yet. */
    public const DEFAULT_DISPLAY_NAME = 'Pusat Tuisyen Think Bright';

    protected $fillable = ['name', 'display_name', 'code', 'address', 'phone', 'is_active'];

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

    /** The business name this branch uses (receipts, payslips, app header). */
    public function displayName(): string
    {
        return $this->display_name ?: self::DEFAULT_DISPLAY_NAME;
    }

    /** Header printed on receipts and payslips: the name, then address lines and contact. */
    public function documentHeader(): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $this->address))));
        if ($this->phone) {
            $lines[] = 'Contact : '.$this->phone;
        }

        return ['name' => mb_strtoupper($this->displayName()), 'lines' => $lines];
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
