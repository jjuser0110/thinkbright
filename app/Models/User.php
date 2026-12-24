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
        'allowances', 'epf', 'socso', 'eis', 'income_tax', 'employer_epf', 'employer_socso', 'employer_eis',
        'handling_teacher_id', 'handling_commission_percent', 'join_date', 'last_day', 'probation_months', 'company_al_per_month',
        'al_carry_forward_limit', 'al_carry_forward_expiry_month',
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
        'no_of_annual_leave' => 'float',
        'no_of_sick_leave' => 'float',
        'email_verified_at' => 'datetime',
        'basic_salary' => 'decimal:2',
        'handling_commission_percent' => 'decimal:2',
        'must_change_password' => 'boolean',
        'join_date' => 'date',
        'last_day' => 'date',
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

    /** Basic salary for the payslip (0 for a teacher paid by commission only). */
    public function monthlyBasic(): float
    {
        return (float) $this->basic_salary;
    }

    /** False until the "last day" migration has run. */
    public static function hasLastDay(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('users', 'last_day');
    }

    /**
     * Days of the month this person was employed (join date to last day, both included) and the days of the month.
     *
     * @return array{0: int, 1: int}
     */
    public function daysEmployed(int $year, int $month): array
    {
        $start = \Carbon\Carbon::create($year, $month, 1);
        $end = $start->copy()->endOfMonth()->startOfDay();
        $from = $this->join_date ? $start->max($this->join_date) : $start;
        $to = $this->last_day ? $end->min($this->last_day) : $end;

        return [$from->gt($to) ? 0 : (int) $from->diffInDays($to) + 1, $start->daysInMonth];
    }

    /** Basic salary for that month: joining or leaving during it is paid by days (basic / days of the month x days employed). */
    public function basicFor(int $year, int $month): float
    {
        [$days, $of] = $this->daysEmployed($year, $month);

        return round($this->monthlyBasic() * $days / $of, 2);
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

    /**
     * Statutory + company AL for the year, without carry forward. Statutory days are given in
     * full from the start; company AL is earned month by month after probation (1 a month from
     * the month after probation up to this month, the whole year for a past year).
     */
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
            $last = $year < now()->year ? 12 : ($year === now()->year ? now()->month : 0);
            $months = $first->year > $year ? 0 : max(0, $last - $first->month + 1);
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

    /**
     * A role is given once, when the account is made: a teacher never becomes an admin. Only the
     * Admins page (superadmin) makes admins. Checked here too, so no form or request can get around it.
     */
    protected static function booted(): void
    {
        static::updating(fn (User $u) => abort_if($u->isDirty('role') && \App\Support\BranchContext::user(), 403));
    }

    /** @var array<int>|null */
    private ?array $branchIdsCache = null;

    /** False until the admin_branch table exists (database update not run yet): then an admin has only users.branch_id. */
    public static function hasBranchTable(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('admin_branch');
    }

    /** The branches this person works in: an admin may have several, everyone else has their own one. */
    public function branchIds(): array
    {
        if ($this->role !== 'admin') {
            return $this->branch_id ? [(int) $this->branch_id] : [];
        }
        if ($this->branchIdsCache === null) {
            $ids = self::hasBranchTable()
                ? \Illuminate\Support\Facades\DB::table('admin_branch')->where('user_id', $this->id)->orderBy('branch_id')->pluck('branch_id')->map(fn ($id) => (int) $id)->all()
                : [];
            $this->branchIdsCache = $ids ?: ($this->branch_id ? [(int) $this->branch_id] : []);
        }

        return $this->branchIdsCache;
    }

    /** Set an admin's branches (Admins page). */
    public function setBranches(array $ids): void
    {
        $this->branchIdsCache = null;
        if (self::hasBranchTable()) {
            \Illuminate\Support\Facades\DB::table('admin_branch')->where('user_id', $this->id)->delete();
            \Illuminate\Support\Facades\DB::table('admin_branch')->insert(array_map(fn ($b) => ['user_id' => $this->id, 'branch_id' => $b], $ids));
        }
    }

    /** The admins who look after a branch (whichever branch the logged-in user is in). */
    public function scopeAdminsOfBranch($query, ?int $branchId)
    {
        return $query->withoutGlobalScope(\App\Models\Scopes\BranchScope::class)->where('role', 'admin')
            ->where(fn ($q) => $q->where('branch_id', $branchId)->when(self::hasBranchTable(),
                fn ($w) => $w->orWhereIn('id', \Illuminate\Support\Facades\DB::table('admin_branch')->where('branch_id', $branchId)->select('user_id'))));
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

    /** The phone number a parent login belongs to (older logins without one: the username is the phone). */
    public function parentPhone(): string
    {
        return self::phoneUsername($this->contact ?: $this->username);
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

    /** Active, and the last day (when set) is not over on $date: they can teach, drive and eat lunch then. */
    public function scopeWorking($query, ?\Carbon\CarbonInterface $date = null)
    {
        return $query->where('is_active', 1)->when(self::hasLastDay(),
            fn ($q) => $q->where(fn ($w) => $w->whereNull('last_day')->orWhereDate('last_day', '>=', ($date ?? today())->toDateString())));
    }

    /** The same for one person. */
    public function worksOn(\Carbon\CarbonInterface $date): bool
    {
        return $this->is_active && (! $this->last_day || $this->last_day->toDateString() >= $date->toDateString());
    }

    public function scopeAdmins($query)
    {
        return $query->whereIn('role', ['admin', 'superadmin']);
    }

    public function routeNotificationForWhatsApp()
    {
        return $this->contact;
    }

    /** True once the leave days can hold halves (database update run); before that the column would round them. */
    public static function halfLeaveDays(): bool
    {
        static $has;

        return $has ??= \Illuminate\Support\Facades\Schema::getColumnType('users', 'no_of_annual_leave') === 'decimal';
    }
}
