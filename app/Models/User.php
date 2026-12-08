<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use Concerns\BelongsToBranch;
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'ic',
        'contact',
        'username',
        'is_active',
        'shortname',
        'bank_id',
        'bank_account',
        'no_of_annual_leave',
        'no_of_sick_leave',
        'basic_salary',
        'max_one_to_one',
        'allowances', 'epf', 'socso', 'eis', 'income_tax', 'employer_epf', 'employer_socso', 'employer_eis',
        'salary_type', 'handling_teacher_id', 'join_date', 'probation_months', 'company_al_per_month',
        'al_carry_forward_limit', 'al_carry_forward_expiry_month',
    ];

    /** How a teacher is paid. EPF / SOCSO / EIS are set per person for every type. */
    public const SALARY_TYPES = [
        'basic' => 'Basic salary + commission',
        'commission_only' => 'Commission only',
        'fixed' => 'Fixed salary + commission',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'basic_salary' => 'decimal:2',
        'must_change_password' => 'boolean',
        'join_date' => 'date',
        'last_login_at' => 'datetime',
    ];

    /** One-to-one classes this user teaches. */
    public function oneToOneClasses()
    {
        // A teacher's own classes, in any branch.
        return $this->hasMany(OneToOneClass::class, 'teacher_id')->allBranches();
    }

    /** 1-to-1 commission for the month: completed lessons taught + handling (see App\Support\Commission). */
    public function oneToOneCommission(int $year, int $month): float
    {
        return \App\Support\Commission::forTeacher($this, $year, $month)['total'];
    }

    public function handlingTeacher()
    {
        return $this->belongsTo(self::class, 'handling_teacher_id')->withoutGlobalScopes();
    }

    /** Basic / fixed salary for the payslip: none for commission-only teachers. */
    public function monthlyBasic(): float
    {
        return $this->salary_type === 'commission_only' ? 0.0 : (float) $this->basic_salary;
    }

    /** Last day of probation, or null when there is no join date / probation. */
    public function probationEnds(): ?\Carbon\Carbon
    {
        return $this->join_date && $this->probation_months
            ? $this->join_date->copy()->addMonthsNoOverflow($this->probation_months)->subDay()
            : null;
    }

    public function leaveApplications()
    {
        // A person's leave follows them when they move branch.
        return $this->hasMany(LeaveApplication::class)->allBranches();
    }

    /**
     * Entitlement in days for a year (default: this year).
     *   sick (MC): no_of_sick_leave, every year.
     *   annual (AL): no_of_annual_leave (statutory days, always given, also during probation)
     *     + company AL: company_al_per_month for each month of the year after probation
     *     + AL carried from last year (at most al_carry_forward_limit), until the end of
     *       al_carry_forward_expiry_month of this year.
     */
    public function leaveEntitlement(string $type, ?int $year = null): float
    {
        if ($type === 'sick') {
            return (float) $this->no_of_sick_leave;
        }
        $year ??= now()->year;

        return $this->baseAnnualLeave($year) + $this->carriedLeave($year);
    }

    /** Statutory + company AL for the year, without carry forward. */
    public function baseAnnualLeave(int $year): float
    {
        $days = (float) $this->no_of_annual_leave;
        if ($perMonth = (float) $this->company_al_per_month) {
            $first = \Carbon\Carbon::create($year, 1, 1);
            if ($ends = $this->probationEnds()) {
                $first = $first->max($ends->copy()->addDay()->startOfMonth());
            } elseif ($this->join_date) {
                $first = $first->max($this->join_date->copy()->startOfMonth());
            }
            $months = $first->year > $year ? 0 : 13 - $first->month;
            $days += $perMonth * $months;
        }

        return $days;
    }

    /** AL carried into $year from last year's unused days (0 after the expiry month). */
    public function carriedLeave(int $year): float
    {
        $limit = (float) $this->al_carry_forward_limit;
        if ($limit <= 0) {
            return 0.0;
        }
        $expiry = $this->al_carry_forward_expiry_month;
        if ($expiry && $year === now()->year && now()->month > $expiry) {
            // Expired: only what was already used from it still counts.
            $unused = max(0, $this->baseAnnualLeave($year - 1) - $this->leaveUsed('annual', $year - 1));
            $usedEarly = (float) $this->leaveApplications()->where('type', 'annual')->where('status', 'approved')
                ->whereYear('start_date', $year)->whereMonth('start_date', '<=', $expiry)->sum('days');

            return min($limit, $unused, $usedEarly);
        }

        return min($limit, max(0, $this->baseAnnualLeave($year - 1) - $this->leaveUsed('annual', $year - 1)));
    }

    /** Approved leave days taken in a year (default: this year), by start date. */
    public function leaveUsed(string $type, ?int $year = null): float
    {
        return (float) $this->leaveApplications()
            ->where('type', $type)
            ->where('status', 'approved')
            ->whereYear('start_date', $year ?? now()->year)
            ->sum('days');
    }

    /** Days still available this year (entitlement minus approved leave). */
    public function leaveBalance(string $type, ?int $year = null): float
    {
        return $this->leaveEntitlement($type, $year) - $this->leaveUsed($type, $year);
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'superadmin'], true);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === 'superadmin';
    }

    /** The superadmin works across all branches and has none of their own. */
    public function needsBranch(): bool
    {
        return ! $this->isSuperadmin();
    }

    /** A parent login: sees only their own children (see KeepParentsInParentArea). */
    public function isParent(): bool
    {
        return $this->role === 'parent';
    }

    /** A parent's children. */
    public function children()
    {
        return $this->belongsToMany(Student::class, 'parent_student', 'parent_id', 'student_id')
            ->withoutGlobalScope(\App\Models\Scopes\BranchScope::class)->withTimestamps()->orderBy('name');
    }

    /** Phone number as a login name: digits only, Malaysian "60…" written as "0…". */
    public static function phoneUsername(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return str_starts_with($digits, '60') ? substr($digits, 1) : $digits;
    }

    /** A parent's first password: the last 6 digits of their phone number. */
    public static function initialParentPassword(?string $phone): string
    {
        return substr(self::phoneUsername($phone), -6);
    }

    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    public function scopeTeachers($query)
    {
        return $query->where('role', 'teacher');
    }

    public function scopeAdmins($query)
    {
        return $query->whereIn('role', ['admin', 'superadmin']);
    }

    public function routeNotificationForWhatsApp()
    {
        return $this->contact;
    }
}
