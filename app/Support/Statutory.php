<?php

namespace App\Support;

use App\Models\Salary;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;

/**
 * EPF, SOCSO and EIS (SIP in Malay) of one month's pay. The rates are DEFAULTS below; a staff
 * member can have each of them switched off, or their own %, on the staff form (saved in Setting "payroll_user_{id}");
 * the steps and rounding are the government's:
 *   EPF    Third Schedule, Part A (from October 2025): RM20 steps up to RM5,000, RM100 steps up to RM20,000,
 *          worked out on the top of the step and rounded up to the next ringgit. A bonus that takes the month
 *          over RM5,000 does not lower the employer's rate.
 *   SOCSO  Act 4, first category, PERKESO table of 2026, without the LINDUNG 24 Jam (SKBBK) amount.
 *   EIS    Act 800 table. SOCSO and EIS stop at RM6,000 (from October 2024).
 *
 * Overtime has no EPF; a bonus has no SOCSO / EIS. Claims (reimbursement) have none of them.
 * resources/views/salary/_statutory_js.blade.php does the same sums while typing, from the same table.
 */
class Statutory
{
    /** Salary columns filled by this class. */
    public const FIELDS = ['epf', 'socso', 'employee_s_p', 'employer_epf', 'employer_socso', 'employer_s_p'];

    /** Earnings the amounts depend on. */
    public const EARNINGS = ['basic', 'overtime', 'commission', 'handling_commission', 'allowances', 'extra'];

    /** Salary columns: employee, employer. */
    public const GROUPS = ['epf' => ['epf', 'employer_epf'], 'socso' => ['socso', 'employer_socso'], 'sip' => ['employee_s_p', 'employer_s_p']];

    /** One person's switches and own % (null = DEFAULTS). */
    private const OWN = ['epf' => true, 'socso' => true, 'sip' => true, 'epf_employee' => null, 'epf_employer' => null,
        'socso_employee' => null, 'socso_employer' => null, 'sip_employee' => null, 'sip_employer' => null];

    /**
     * THE DEFAULT RATES (%), the only place they are set. When the government changes a rate, change it here
     * (and BANDS below, from the new PERKESO table); salaries already made keep their amounts.
     *   EPF    employee 11; employer 13 for wages up to RM5,000, 12 above. KWSP Third Schedule Part A, from October 2025.
     *   SOCSO  employee 0.5, employer 1.75. PERKESO Act 4, first category, table of 2026.
     *   EIS    employee 0.2, employer 0.2. PERKESO Act 800.
     *   ceiling: SOCSO and EIS wage limit RM6,000, from October 2024.
     */
    public const DEFAULTS = ['epf_employee' => 11, 'epf_employer' => 13, 'epf_employer_high' => 12,
        'socso_employee' => 0.5, 'socso_employer' => 1.75, 'sip_employee' => 0.2, 'sip_employer' => 0.2, 'ceiling' => 6000];

    /** Wages up to (RM) => SOCSO employer, SOCSO employee, EIS (the same for both). The last row is also for higher wages. */
    public const BANDS = [
        [30, 0.40, 0.10, 0.05], [50, 0.70, 0.20, 0.10], [70, 1.10, 0.30, 0.15], [100, 1.50, 0.40, 0.20],
        [140, 2.10, 0.60, 0.25], [200, 2.95, 0.85, 0.35], [300, 4.35, 1.25, 0.50], [400, 6.15, 1.75, 0.70],
        [500, 7.85, 2.25, 0.90], [600, 9.65, 2.75, 1.10], [700, 11.35, 3.25, 1.30], [800, 13.15, 3.75, 1.50],
        [900, 14.85, 4.25, 1.70], [1000, 16.65, 4.75, 1.90], [1100, 18.35, 5.25, 2.10], [1200, 20.15, 5.75, 2.30],
        [1300, 21.85, 6.25, 2.50], [1400, 23.65, 6.75, 2.70], [1500, 25.35, 7.25, 2.90], [1600, 27.15, 7.75, 3.10],
        [1700, 28.85, 8.25, 3.30], [1800, 30.65, 8.75, 3.50], [1900, 32.35, 9.25, 3.70], [2000, 34.15, 9.75, 3.90],
        [2100, 35.85, 10.25, 4.10], [2200, 37.65, 10.75, 4.30], [2300, 39.35, 11.25, 4.50], [2400, 41.15, 11.75, 4.70],
        [2500, 42.85, 12.25, 4.90], [2600, 44.65, 12.75, 5.10], [2700, 46.35, 13.25, 5.30], [2800, 48.15, 13.75, 5.50],
        [2900, 49.85, 14.25, 5.70], [3000, 51.65, 14.75, 5.90], [3100, 53.35, 15.25, 6.10], [3200, 55.15, 15.75, 6.30],
        [3300, 56.85, 16.25, 6.50], [3400, 58.65, 16.75, 6.70], [3500, 60.35, 17.25, 6.90], [3600, 62.15, 17.75, 7.10],
        [3700, 63.85, 18.25, 7.30], [3800, 65.65, 18.75, 7.50], [3900, 67.35, 19.25, 7.70], [4000, 69.15, 19.75, 7.90],
        [4100, 70.85, 20.25, 8.10], [4200, 72.65, 20.75, 8.30], [4300, 74.35, 21.25, 8.50], [4400, 76.15, 21.75, 8.70],
        [4500, 77.85, 22.25, 8.90], [4600, 79.65, 22.75, 9.10], [4700, 81.35, 23.25, 9.30], [4800, 83.15, 23.75, 9.50],
        [4900, 84.85, 24.25, 9.70], [5000, 86.65, 24.75, 9.90], [5100, 88.35, 25.25, 10.10], [5200, 90.15, 25.75, 10.30],
        [5300, 91.85, 26.25, 10.50], [5400, 93.65, 26.75, 10.70], [5500, 95.35, 27.25, 10.90], [5600, 97.15, 27.75, 11.10],
        [5700, 98.85, 28.25, 11.30], [5800, 100.65, 28.75, 11.50], [5900, 102.35, 29.25, 11.70], [6000, 104.15, 29.75, 11.90],
    ];

    /** The rates to use: DEFAULTS, then this person's switches and own %. */
    public static function config(?User $user = null, ?Carbon $month = null): array
    {
        $c = array_map('floatval', self::DEFAULTS);
        $own = self::own($user?->id);
        $c['on'] = array_intersect_key($own, self::GROUPS);
        foreach (array_diff_key($own, self::GROUPS) as $key => $percent) {
            if ($percent !== null) {
                $c[$key] = (float) $percent;
                if ($key === 'epf_employer') {
                    $c['epf_employer_high'] = (float) $percent;   // at every wage
                }
            }
        }
        // From 60 other rates apply: typed by hand each month, unless switched off or given both own %.
        $c['typed'] = [];
        if ($user && self::isSixty($user, $month ?? now())) {
            $c['typed'] = array_values(array_filter(array_keys(self::GROUPS),
                fn ($g) => $own[$g] && ($own[$g.'_employee'] === null || $own[$g.'_employer'] === null)));
        }

        return $c;
    }

    /** One person's switches and own % (keys of OWN). */
    public static function own(?int $userId): array
    {
        return array_merge(self::OWN, $userId ? (array) json_decode((string) Setting::get('payroll_user_'.$userId, ''), true) : []);
    }

    /** Who may see and change a teacher's pay settings (salary, allowance, tax, switches and %): admins and the superadmin. Admin accounts have no pay. */
    public static function canSet(User $by, ?User $for): bool
    {
        return $by->isAdmin() && (! $for || $for->isTeacher());
    }

    public static function saveOwn(int $userId, array $own): void
    {
        $own = array_merge(self::OWN, array_intersect_key($own, self::OWN));
        if ($own != self::own($userId)) {
            Setting::set('payroll_user_'.$userId, json_encode($own));
        }
    }

    /** For showing: ['EPF' => ['11%', '13% / 12%'], ...], employee then employer; null when switched off. */
    public static function rates(array $c): array
    {
        $pct = fn (string $k) => round($c[$k], 2).'%';
        $high = $c['epf_employer_high'] != $c['epf_employer'] ? ' / '.$pct('epf_employer_high') : '';

        return ['EPF' => $c['on']['epf'] ? [$pct('epf_employee'), $pct('epf_employer').$high] : null,
            'SOCSO' => $c['on']['socso'] ? [$pct('socso_employee'), $pct('socso_employer')] : null,
            'EIS' => $c['on']['sip'] ? [$pct('sip_employee'), $pct('sip_employer')] : null];
    }

    /** @return array{0: float, 1: float} employee, employer */
    public static function epf(float $wages, float $bonus = 0, array $c = self::DEFAULTS): array
    {
        // In sen and 1/100 %, so steps and rounding up are exact.
        $w = (int) round($wages * 100);
        if ($w <= 1000) {
            return [0.0, 0.0];
        }
        $top = match (true) {
            $w <= 500000 => intdiv($w + 1999, 2000) * 2000,
            $w <= 2000000 => intdiv($w + 9999, 10000) * 10000,
            default => $w,
        };
        $employer = $w - (int) round($bonus * 100) <= 500000 ? $c['epf_employer'] : $c['epf_employer_high'];
        $ringgit = fn ($percent) => (float) intdiv($top * (int) round($percent * 100) + 999999, 1000000);

        return [$ringgit($c['epf_employee']), $ringgit($employer)];
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} SOCSO employee, SOCSO employer, EIS employee, EIS employer */
    public static function socsoSip(float $wages, array $c = self::DEFAULTS): array
    {
        $w = min((int) round($wages * 100), (int) round($c['ceiling'] * 100));
        if ($w <= 0) {
            return [0.0, 0.0, 0.0, 0.0];
        }
        $from = 0;
        $row = null;
        foreach (self::BANDS as $band) {
            if ($w <= $band[0] * 100) {
                $row = $band;
                break;
            }
            $from = $band[0];
        }
        $middle = $row ? ($from + $row[0]) * 50 : intdiv($w + 9999, 10000) * 10000 - 5000;   // sen; RM100 steps above the table
        // The official amount at the official rate; at another rate, that rate of the middle of the step, to the nearest 5 sen.
        $amount = fn (string $rate, int $column) => $row && abs($c[$rate] - self::DEFAULTS[$rate]) < 0.001 ? (float) $row[$column]
            : intdiv(2 * $middle * (int) round($c[$rate] * 100) + 50000, 100000) * 5 / 100;

        return [$amount('socso_employee', 2), $amount('socso_employer', 1), $amount('sip_employee', 3), $amount('sip_employer', 3)];
    }

    /** The automatic amounts for these earnings (keys of EARNINGS; missing = 0). Amounts to be typed by hand are left out. */
    public static function amounts(array $earnings, array $c = self::DEFAULTS): array
    {
        $n = fn (string $k) => (float) ($earnings[$k] ?? 0);
        $usual = $n('basic') + $n('commission') + $n('handling_commission') + $n('allowances');
        [$socso, $employerSocso, $sip, $employerSip] = self::socsoSip($usual + $n('overtime'), $c);
        $all = ['epf' => self::epf($usual + $n('extra'), $n('extra'), $c), 'socso' => [$socso, $employerSocso], 'sip' => [$sip, $employerSip]];

        $out = [];
        foreach (self::GROUPS as $g => $fields) {
            if (! in_array($g, $c['typed'] ?? [], true)) {
                $out += array_combine($fields, ($c['on'][$g] ?? true) ? $all[$g] : [0.0, 0.0]);
            }
        }

        return $out;
    }

    /** 60 or older in that month, by IC. */
    public static function isSixty(User $user, Carbon $month): bool
    {
        $ic = preg_replace('/\D/', '', (string) $user->ic);
        if (strlen($ic) !== 12) {
            return false;
        }
        [$yy, $mm, $dd] = array_map('intval', str_split(substr($ic, 0, 6), 2));
        $born = ($yy > now()->year % 100 ? 1900 : 2000) + $yy;

        return checkdate($mm, $dd, $born) && Carbon::create($born, $mm, $dd)->addYears(60)->lte($month->copy()->endOfMonth());
    }

    /** The automatic amounts of a salary. */
    public static function for(Salary $salary): array
    {
        $c = self::config($salary->user, Carbon::create((int) $salary->year, (int) $salary->month, 1));

        return self::amounts($salary->only(self::EARNINGS), $c);
    }

    /** Fill in the empty ones; a typed amount (also 0) stays. */
    public static function fill(Salary $salary): Salary
    {
        foreach (self::for($salary) as $field => $amount) {
            $salary->{$field} ??= $amount;
        }

        return $salary;
    }

    /** After earnings change: amounts that were automatic follow, typed ones stay. $before = self::for() before the change. */
    public static function follow(Salary $salary, array $before): Salary
    {
        foreach (self::for($salary) as $field => $amount) {
            if ($salary->{$field} === null || ! self::differs($salary->{$field}, $before[$field] ?? $amount)) {
                $salary->{$field} = $amount;
            }
        }

        return $salary;
    }

    public static function differs($a, $b): bool
    {
        return abs((float) $a - (float) $b) > 0.004;
    }
}
