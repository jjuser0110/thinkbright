<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use Concerns\BelongsToBranch;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'c_name',
        'dob',
        'ic',
        'level',
        'deposit',
        'class',
        'school_id',
        'parent_name',
        'parent_contact',
        'parent_relation',
        'parent_name_2',
        'parent_contact_2',
        'parent_relation_2',
        'is_active',
        'daycare',
        'daycare_fee',
        'bath_lunch',
        'bath_lunch_fee',
        'bath', 'bath_fee',
        'lunch', 'lunch_fee',
        'tea_break', 'tea_break_fee',
        'lunch_days',
        'transport',
        'transport_fee',
    ];

    protected $casts = [
        'daycare' => 'boolean',
        'bath_lunch' => 'boolean',
        'bath' => 'boolean',
        'lunch' => 'boolean',
        'tea_break' => 'boolean',
        'transport' => 'boolean',
        'daycare_fee' => 'decimal:2',
        'bath_lunch_fee' => 'decimal:2',
        'bath_fee' => 'decimal:2',
        'lunch_fee' => 'decimal:2',
        'tea_break_fee' => 'decimal:2',
        'lunch_days' => 'array',
        'transport_fee' => 'decimal:2',
    ];

    /** Services with no default price: typed on the student (see feeMissing). */
    public const PRICED = ['bath', 'lunch', 'tea_break', 'transport'];

    /** False until the bath / lunch / tea break columns exist (database update not run yet): then only Bath & Lunch. */
    public static function hasFoodColumns(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('students', 'tea_break');
    }

    /** Everything charged in the bill's food column, any mix of them. @return array<string, string> key => name */
    public static function foodServices(): array
    {
        return ['bath_lunch' => __('Bath & lunch')]
            + (self::hasFoodColumns() ? ['bath' => __('Bath'), 'lunch' => __('Lunch'), 'tea_break' => __('Tea break')] : []);
    }

    /** Lunch is in what they pay every month (else a lunch eaten is charged per meal). */
    public function paysLunchMonthly(): bool
    {
        return $this->bath_lunch || $this->lunch;
    }

    /** Takes it, also as part of Bath & Lunch: 'bath', 'lunch' or 'tea_break'. */
    public function takes(string $service): bool
    {
        return (bool) $this->{$service} || ($this->bath_lunch && in_array($service, ['bath', 'lunch'], true));
    }

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function oneToOneClasses()
    {
        return $this->hasMany(OneToOneClass::class);
    }

    public function secondaryEnrolments()
    {
        return $this->hasMany(SecondaryEnrolment::class);
    }

    /** Parent logins linked to this student. */
    public function parents()
    {
        return $this->belongsToMany(User::class, 'parent_student', 'student_id', 'parent_id')
            ->withoutGlobalScope(\App\Models\Scopes\BranchScope::class)->withTimestamps();
    }

    /** True when this student usually eats lunch that day: Bath & Lunch and Lunch follow daycare, every Mon-Fri. */
    public function eatsLunchOn(\Carbon\CarbonInterface $date): bool
    {
        return $this->paysLunchMonthly() && $date->isWeekday();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    /** School level: Year 1 – 6 (primary) are stored as 1 – 6, Form 1 – 6 (secondary) as 7 – 12. */
    public const LEVELS = [1 => 'Year 1', 2 => 'Year 2', 3 => 'Year 3', 4 => 'Year 4', 5 => 'Year 5', 6 => 'Year 6',
        7 => 'Form 1', 8 => 'Form 2', 9 => 'Form 3', 10 => 'Form 4', 11 => 'Form 5', 12 => 'Form 6'];

    /** "Year 4" / "Form 2", or null when no level is set. */
    public function levelName(): ?string
    {
        return isset(self::LEVELS[(int) $this->level]) ? __(self::LEVELS[(int) $this->level]) : ($this->level ? (string) $this->level : null);
    }

    /** The secondary class level that fits the student (form1 – form6), null for primary or no level. */
    public function secondaryLevel(): ?string
    {
        return (int) $this->level >= 7 && (int) $this->level <= 12 ? 'form'.((int) $this->level - 6) : null;
    }

    public function displayName(): string
    {
        return trim($this->name.($this->c_name ? ' '.$this->c_name : ''));
    }

    /**
     * Effective monthly charges from this student's enrolment.
     * Custom amounts on the student win; otherwise Fee Setting (daycare, bath & lunch)
     * are used; bath, lunch, tea break and transport are always the student's own price. Services not taken are 0.
     * One-to-one fees cover classes running in the given month (default: classes running today).
     *
     * @return array{daycare: float, bath_lunch: float, bath: float, lunch: float, tea_break: float, transport: float, one_to_one: float, total: float}
     */
    public function monthlyCharges(?int $year = null, ?int $month = null): array
    {
        $own = ['bath' => 'bath', 'lunch' => 'lunch', 'tea_break' => 'tea_break'];
        $transport = $this->transport ? (float) $this->transport_fee : 0.0;
        if ($year && $month) {
            // A real month: daycare, bath & meals and transport by days present, 1-to-1 by lessons (see FeeBreakdown).
            $breakdown = \App\Support\FeeBreakdown::for($this, $year, $month);
            $transport = (float) ($breakdown['transport']['amount'] ?? 0);
            $daycare = (float) ($breakdown['daycare']['amount'] ?? 0);
            $bathLunch = (float) ($breakdown['bath_lunch']['amount'] ?? 0);
            $own = array_map(fn ($k) => (float) ($breakdown[$k]['amount'] ?? 0), $own);
            $oneToOne = (float) collect($breakdown['one_to_one'])->sum('amount');
            // Lessons cancelled earlier (already paid) come off this month's 1-to-1 fee.
            $oneToOne = max(0.0, round($oneToOne - MakeupLesson::deductionsFor($this->id, $year, $month), 2));
            $secondary = (float) collect($breakdown['secondary'])->sum('amount');
            // Secondary lessons with no make-up come off too (see SecondaryMakeup::deductionsFor).
            $secondary = max(0.0, round($secondary - SecondaryMakeup::deductionsFor($this->id, $year, $month)->sum('amount'), 2));
        } else {
            $daycare = $this->daycare ? (float) ($this->daycare_fee ?? Setting::daycareFee()) : 0.0;
            $bathLunch = $this->bath_lunch ? (float) ($this->bath_lunch_fee ?? Setting::bathLunchFee()) : 0.0;
            $own = array_map(fn ($k) => $this->{$k} ? (float) $this->{$k.'_fee'} : 0.0, $own);
            $oneToOne = (float) $this->oneToOneClasses()->currentlyActive()->sum('monthly_fee');
            $secondary = SecondaryClass::ready() ? (float) $this->secondaryEnrolments()->allBranches()->with('secondaryClass')->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->get()->pluck('secondaryClass')->filter(fn ($c) => $c && $c->is_active)->sum('monthly_fee') : 0.0;
        }

        return [
            'daycare' => $daycare,
            'bath_lunch' => $bathLunch,
            ...$own,
            'transport' => $transport,
            'one_to_one' => $oneToOne,
            'secondary' => $secondary,
            'total' => $daycare + $bathLunch + array_sum($own) + $transport + $oneToOne + $secondary,
        ];
    }

    /** True when a service without a default price (PRICED) is taken but has no price (0 counts as none). */
    public function feeMissing(string $service): bool
    {
        return in_array($service, self::PRICED, true) && $this->{$service} && ! ($this->{$service.'_fee'} > 0);
    }
}
