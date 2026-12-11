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
        'lunch_days',
        'transport',
        'transport_fee',
    ];

    protected $casts = [
        'daycare' => 'boolean',
        'bath_lunch' => 'boolean',
        'transport' => 'boolean',
        'daycare_fee' => 'decimal:2',
        'bath_lunch_fee' => 'decimal:2',
        'lunch_days' => 'array',
        'transport_fee' => 'decimal:2',
    ];

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    public function oneToOneClasses()
    {
        return $this->hasMany(OneToOneClass::class);
    }

    /** Parent logins linked to this student. */
    public function parents()
    {
        return $this->belongsToMany(User::class, 'parent_student', 'student_id', 'parent_id')
            ->withoutGlobalScope(\App\Models\Scopes\BranchScope::class)->withTimestamps();
    }

    /** True when this student usually eats lunch on that weekday (Bath & Lunch, and the day is one of their lunch days). */
    public function eatsLunchOn(\Carbon\CarbonInterface $date): bool
    {
        return (bool) $this->bath_lunch && $date->isWeekday()
            && ($this->lunch_days === null || $this->lunch_days === [] || in_array($date->dayOfWeekIso, array_map('intval', $this->lunch_days), true));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function displayName(): string
    {
        return trim($this->name.($this->c_name ? ' '.$this->c_name : ''));
    }

    /**
     * Effective monthly charges from this student's enrolment.
     * Custom amounts on the student win; otherwise Fee Setting (daycare, bath & lunch)
     * and the school's transport fee are used. Services not taken are 0.
     * One-to-one fees cover classes running in the given month (default: classes running today).
     *
     * @return array{daycare: float, bath_lunch: float, transport: float, one_to_one: float, total: float}
     */
    public function monthlyCharges(?int $year = null, ?int $month = null): array
    {
        $transport = $this->transport ? (float) ($this->transport_fee ?? $this->school?->transport_fee ?? 0) : 0.0;
        if ($year && $month) {
            // A real month: daycare and bath & lunch by days present, 1-to-1 by lessons (see FeeBreakdown).
            $breakdown = \App\Support\FeeBreakdown::for($this, $year, $month);
            $daycare = (float) ($breakdown['daycare']['amount'] ?? 0);
            $bathLunch = (float) ($breakdown['bath_lunch']['amount'] ?? 0);
            $oneToOne = (float) collect($breakdown['one_to_one'])->sum('amount');
            // Lessons cancelled earlier (already paid) come off this month's 1-to-1 fee.
            $oneToOne = max(0.0, round($oneToOne - MakeupLesson::deductionsFor($this->id, $year, $month), 2));
        } else {
            $daycare = $this->daycare ? (float) ($this->daycare_fee ?? Setting::daycareFee()) : 0.0;
            $bathLunch = $this->bath_lunch ? (float) ($this->bath_lunch_fee ?? Setting::bathLunchFee()) : 0.0;
            $oneToOne = (float) $this->oneToOneClasses()->currentlyActive()->sum('monthly_fee');
        }

        return [
            'daycare' => $daycare,
            'bath_lunch' => $bathLunch,
            'transport' => $transport,
            'one_to_one' => $oneToOne,
            'total' => $daycare + $bathLunch + $transport + $oneToOne,
        ];
    }

    /** True when transport is taken but neither the student nor the school has a fee set. */
    public function transportFeeMissing(): bool
    {
        return $this->transport && is_null($this->transport_fee) && is_null($this->school?->transport_fee);
    }
}
