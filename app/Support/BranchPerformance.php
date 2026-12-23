<?php

namespace App\Support;

use App\Models\Branch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money and head-count summary per branch and per month, from the existing records:
 *   billed / collected  - monthly bills (accounts), by billing month; collected = bills marked paid
 *   extra               - Extra Received
 *   expenses            - Payments (rent, bills, supplies)
 *   food                - Food purchases (old records; counted as lunch)
 *   lunch / transport / other_costs - expenses + food, split the way the Expenses page does
 *   salary              - Salaries marked paid (employer total paid)
 *   salary_unpaid       - Salaries of the month not paid yet (not in costs, shown apart)
 *   net                 - collected + extra - expenses - food - salary (same as "Outstanding" on Monthly Account)
 *
 * Months are written as YYYYMM numbers, e.g. 202612.
 */
class BranchPerformance
{
    public const MONEY = ['billed', 'collected', 'extra', 'expenses', 'food', 'lunch', 'transport', 'salary', 'salary_unpaid'];

    private ?Collection $loaded = null;

    /**
     * @param  int[]  $branchIds  branches to include
     */
    public function __construct(public array $branchIds, public int $from = 0, public int $to = 0)
    {
    }

    private function rows(): Collection
    {
        return $this->loaded ??= $this->load();
    }

    /** Totals for the whole period, one entry per branch id. */
    public function byBranch(): Collection
    {
        return collect($this->branchIds)->mapWithKeys(fn ($id) => [
            $id => $this->sum($this->rows()->where('branch_id', $id)),
        ]);
    }

    /** Totals per month (all chosen branches added together), every month in the period listed. */
    public function byMonth(): Collection
    {
        $months = collect();
        for ($ym = $this->from; $ym <= $this->to; $ym = self::nextMonth($ym)) {
            $months[$ym] = $this->sum($this->rows()->where('ym', $ym));
        }

        return $months;
    }

    /** Totals for everything chosen. */
    public function total(): array
    {
        return $this->sum($this->rows());
    }

    /** Current head counts per branch id: students, teachers, admins (active only). */
    public function headCounts(): Collection
    {
        $students = DB::table('students')->whereNull('deleted_at')->where('is_active', 1)
            ->whereIn('branch_id', $this->branchIds)->groupBy('branch_id')
            ->selectRaw('branch_id, count(*) as total')->pluck('total', 'branch_id');
        $staff = DB::table('users')->where('is_active', 1)->whereIn('branch_id', $this->branchIds)
            ->groupBy('branch_id', 'role')->selectRaw('branch_id, role, count(*) as total')->get();

        return collect($this->branchIds)->mapWithKeys(fn ($id) => [$id => [
            'students' => (int) ($students[$id] ?? 0),
            'teachers' => (int) $staff->where('branch_id', $id)->where('role', 'teacher')->sum('total'),
            'admins' => \App\Models\User::adminsOfBranch($id)->where('is_active', 1)->count(),
        ]]);
    }

    /** Services counted by serviceCounts(), with their labels. */
    public const SERVICES = ['daycare' => 'Daycare', 'bath_lunch' => 'Bath & Lunch', 'bath' => 'Bath', 'lunch' => 'Lunch', 'tea_break' => 'Tea break', 'transport' => 'Transport', 'one_to_one' => '1-to-1', 'secondary' => 'Secondary'];

    /** Active students per branch id and service, now. */
    public function serviceCounts(): Collection
    {
        $flags = array_diff(array_keys(self::SERVICES), ['one_to_one', 'secondary']);
        $rows = DB::table('students')->whereNull('deleted_at')->where('is_active', 1)->whereIn('branch_id', $this->branchIds)->groupBy('branch_id')
            ->selectRaw('branch_id, '.implode(', ', array_map(fn ($k) => "SUM(CASE WHEN {$k} = 1 THEN 1 ELSE 0 END) as {$k}", $flags)))->get()->keyBy('branch_id');
        $oneToOne = DB::table('students')->whereNull('deleted_at')->where('is_active', 1)->whereIn('branch_id', $this->branchIds)
            ->whereIn('id', \App\Models\OneToOneClass::allBranches()->currentlyActive()->select('student_id'))
            ->groupBy('branch_id')->selectRaw('branch_id, COUNT(*) as total')->pluck('total', 'branch_id');
        // Students in a running secondary class now.
        $secondary = \App\Models\SecondaryClass::ready() ? DB::table('students')->whereNull('deleted_at')->where('is_active', 1)->whereIn('branch_id', $this->branchIds)
            ->whereIn('id', \App\Models\SecondaryEnrolment::allBranches()->whereDate('start_date', '<=', today())
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->whereIn('secondary_class_id', \App\Models\SecondaryClass::allBranches()->running()->select('id'))->select('student_id'))
            ->groupBy('branch_id')->selectRaw('branch_id, COUNT(*) as total')->pluck('total', 'branch_id') : collect();

        return collect($this->branchIds)->mapWithKeys(fn ($id) => [$id => collect($flags)
            ->mapWithKeys(fn ($k) => [$k => (int) ($rows[$id]->{$k} ?? 0)])->all()
            + ['one_to_one' => (int) ($oneToOne[$id] ?? 0), 'secondary' => (int) ($secondary[$id] ?? 0)]]);
    }

    public static function nextMonth(int $ym): int
    {
        return $ym % 100 === 12 ? (intdiv($ym, 100) + 1) * 100 + 1 : $ym + 1;
    }

    public static function label(int $ym): string
    {
        return sprintf('%02d/%d', $ym % 100, intdiv($ym, 100));
    }

    private function sum(Collection $rows): array
    {
        $m = [];
        foreach (self::MONEY as $key) {
            $m[$key] = round((float) $rows->sum($key), 2);
        }
        $m['lunch'] = round($m['lunch'] + $m['food'], 2);
        $m['other_costs'] = round($m['expenses'] + $m['food'] - $m['lunch'] - $m['transport'], 2);
        $m['income'] = $m['collected'] + $m['extra'];
        $m['costs'] = $m['expenses'] + $m['food'] + $m['salary'];
        $m['net'] = round($m['income'] - $m['costs'], 2);
        $m['unpaid'] = round($m['billed'] - $m['collected'], 2);

        return $m;
    }

    /** One row per branch, month and source, with only that source's figures filled in. */
    private function load(): Collection
    {
        if (empty($this->branchIds)) {
            return collect();
        }

        $ym = fn (string $t) => "CAST({$t}.year AS UNSIGNED) * 100 + CAST({$t}.month AS UNSIGNED)";

        $bills = DB::table('accounts as a')
            ->join('account_months as m', 'm.id', '=', 'a.account_month_id')
            ->whereNull('a.deleted_at')->whereNull('m.deleted_at')->where('m.is_active', 1)
            ->whereIn('a.branch_id', $this->branchIds)
            ->whereRaw($ym('m').' BETWEEN ? AND ?', [$this->from, $this->to])
            ->groupBy('a.branch_id', DB::raw($ym('m')))
            ->selectRaw('a.branch_id, '.$ym('m').' as ym, SUM(a.total) as billed, SUM(CASE WHEN a.paid IS NULL THEN 0 ELSE a.total END) as collected')
            ->get();

        $simple = [
            'extra' => ['extra_receiveds', 'amount'],
            'expenses' => ['payments', 'amount'],
            'food' => ['food', 'total'],
        ];
        $rows = $bills;
        foreach ($simple as $key => [$table, $column]) {
            $rows = $rows->concat(DB::table($table)
                ->whereNull('deleted_at')
                // A paid salary is also an expense row (category salary): it is already in "salary".
                ->when($table === 'payments', fn ($q) => $q->where(fn ($w) => $w->whereNull('source_type')->orWhere('source_type', '!=', \App\Models\Salary::class)))
                ->whereIn('branch_id', $this->branchIds)
                ->whereRaw($ym($table).' BETWEEN ? AND ?', [$this->from, $this->to])
                ->groupBy('branch_id', DB::raw($ym($table)))
                ->selectRaw("branch_id, {$ym($table)} as ym, SUM({$column}) as {$key}".($table === 'payments'
                    ? ", SUM(CASE WHEN category = 'lunch' THEN amount ELSE 0 END) as lunch, SUM(CASE WHEN category IN ('transport', 'driver') THEN amount ELSE 0 END) as transport" : ''))
                ->get());
        }

        // Only money that really left counts as a cost: a salary counts once it is marked paid.
        $rows = $rows->concat(DB::table('salaries')->whereNull('deleted_at')
            ->whereIn('branch_id', $this->branchIds)
            ->whereRaw($ym('salaries').' BETWEEN ? AND ?', [$this->from, $this->to])
            ->groupBy('branch_id', DB::raw($ym('salaries')))
            ->selectRaw("branch_id, {$ym('salaries')} as ym, SUM(CASE WHEN paid_at IS NULL THEN 0 ELSE employer_total_paid END) as salary, SUM(CASE WHEN paid_at IS NULL THEN employer_total_paid ELSE 0 END) as salary_unpaid")
            ->get());

        return $rows->map(fn ($r) => array_merge(array_fill_keys(self::MONEY, 0), (array) $r, ['ym' => (int) $r->ym, 'branch_id' => (int) $r->branch_id]));
    }
}
