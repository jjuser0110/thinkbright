<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Other income besides school fees (room rent, hall rental...). Counted in the month it was received. */
class ExtraReceived extends Model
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
        'received_date',
        'payer',
        'category',
        'covers_from',
        'covers_to',
    ];

    protected $casts = ['received_date' => 'date'];

    /** Suggested types; any other type can be typed in (e.g. Book sales, Workshop). */
    public const SUGGESTED = ['Room rental', 'Hall / event rental', 'Other'];

    public function categoryLabel(): string
    {
        return $this->category ? __($this->category) : __('Other');
    }

    /** Suggested types plus the ones used before. */
    public static function types(): array
    {
        return collect(self::SUGGESTED)->merge(static::whereNotNull('category')->distinct()->pluck('category'))->unique()->values()->all();
    }

    /** "Dec 2026 – Feb 2027 (3 months)", or null when it is just the month received. */
    public function coversText(): ?string
    {
        if (! $this->covers_from) {
            return null;
        }
        $from = \Carbon\Carbon::createFromFormat('Y-m-d', $this->covers_from.'-01');
        $to = \Carbon\Carbon::createFromFormat('Y-m-d', ($this->covers_to ?: $this->covers_from).'-01');
        $months = $from->diffInMonths($to) + 1;

        return $from->format('M Y').($months > 1 ? ' – '.$to->format('M Y') : '').' ('.trans_choice(':count month|:count months', (int) $months, ['count' => (int) $months]).')';
    }
    
    public function getMonthNameAttribute(){
        return date("F", mktime(0, 0, 0, $this->month, 10));
    }
}
