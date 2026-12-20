<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\ExtraReceived;
use App\Models\Food;
use App\Models\LunchDay;
use App\Models\Payment;
use App\Models\Salary;
use App\Support\BranchPerformance;
use App\Support\FeeBreakdown;
use Illuminate\Http\Request;

/**
 * Reports: all money in one place, filtered by month range and branch. The superadmin can see
 * every branch (or one); a branch admin only their own. Teachers and parents have no access.
 */
class ReportController extends Controller
{
    public const TYPES = [
        'summary' => 'Monthly summary',
        'billing' => 'Billing & outstanding',
        'receipts' => 'Payments received',
        'income' => 'Income & extra earnings',
        'expenses' => 'Expenses',
        'lunch' => 'Lunch & tea break',
        'transport' => 'Transport',
        'payroll' => 'Payroll',
    ];

    /** Report types this user may open (Payroll lists each person's pay: superadmin only). */
    public static function typesFor($user): array
    {
        return $user?->isSuperadmin() ? self::TYPES : array_diff_key(self::TYPES, ['payroll' => 1]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $f = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', array_keys(self::TYPES))],
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m', 'after_or_equal:from'],
            'branch' => ['nullable', 'string', 'max:10'],
            'category' => ['nullable', 'in:'.implode(',', array_keys(['salary' => 1] + Payment::CATEGORIES))],
            'status' => ['nullable', 'in:paid,unpaid'],
            'q' => ['nullable', 'string', 'max:100'],
            'into' => ['nullable', 'string', 'max:20'],
        ]);
        $type = $f['type'] ?? 'summary';
        // Per-person salaries are for the superadmin only; admins still see salary totals in the summary.
        abort_if($type === 'payroll' && ! $user->isSuperadmin(), 403);
        $from = $f['from'] ?? now()->format('Y-m');
        $to = $f['to'] ?? $from;
        [$fromYm, $toYm] = [(int) str_replace('-', '', $from), (int) str_replace('-', '', $to)];

        $branches = $user->isSuperadmin() ? Branch::orderBy('name')->get() : Branch::whereKey(\App\Support\BranchContext::filterId())->get();
        // The branch picked in the top bar (a branch link on this page switches it, like the top bar).
        if ($user->isSuperadmin() && ! empty($f['branch'])) {
            \App\Support\BranchContext::select($f['branch'] === 'all' ? null : Branch::findOrFail((int) $f['branch'])->id);
        }
        $branchId = \App\Support\BranchContext::filterId();
        $ids = $branchId ? [$branchId] : $branches->pluck('id')->all();

        $ym = fn (string $t = '') => "CAST({$t}year AS UNSIGNED) * 100 + CAST({$t}month AS UNSIGNED)";
        $inRange = fn ($q, string $t = '') => $q->whereRaw($ym($t).' BETWEEN ? AND ?', [$fromYm, $toYm]);

        $data = match ($type) {
            'summary' => $this->summary($ids, $fromYm, $toYm, $user->isSuperadmin() && ! $branchId && count($ids) > 1),
            'billing' => ['accounts' => Account::allBranches()->with(['student', 'month'])->whereIn('accounts.branch_id', $ids)
                    ->join('account_months as m', 'm.id', '=', 'accounts.account_month_id')->whereNull('m.deleted_at')->where('m.is_active', 1)
                    ->whereRaw($ym('m.').' BETWEEN ? AND ?', [$fromYm, $toYm])
                    ->when(($f['status'] ?? null) === 'paid', fn ($q) => $q->whereNotNull('accounts.paid'))
                    ->when(($f['status'] ?? null) === 'unpaid', fn ($q) => $q->whereNull('accounts.paid')->where('accounts.total', '>', 0))
                    ->when($f['q'] ?? null, fn ($q, $s) => $q->whereHas('student', fn ($w) => $w->allBranches()->where('name', 'like', '%'.$s.'%')))
                    ->orderBy('m.year')->orderBy('m.month')->select('accounts.*')->get(),
                'months' => $inRange(AccountMonth::allBranches()->whereIn('branch_id', $ids)->where('is_active', 1))->get()],
            // Bills marked paid, by the date they were paid: receipt, where the money went.
            'receipts' => ['accounts' => Account::allBranches()->with(['student', 'month', 'paidInto.bank'])->whereIn('branch_id', $ids)->whereNotNull('paid')
                    ->whereBetween('paid', [$from.'-01 00:00:00', \Carbon\Carbon::createFromFormat('Y-m', $to)->endOfMonth()->endOfDay()])
                    ->when(($f['into'] ?? null) === 'cash', fn ($q) => $q->whereNull('paid_bank_account_id'))
                    ->when(ctype_digit((string) ($f['into'] ?? '')), fn ($q) => $q->where('paid_bank_account_id', (int) $f['into']))
                    ->when($f['q'] ?? null, fn ($q, $s) => $q->whereHas('student', fn ($w) => $w->allBranches()->where('name', 'like', '%'.$s.'%')))
                    ->orderBy('paid')->get(),
                'bankAccounts' => \App\Models\BankAccount::allBranches()->with('bank')->whereIn('branch_id', $ids)->orderBy('account_name')->get()],
            'income' => ['extra' => $inRange(ExtraReceived::allBranches()->whereIn('branch_id', $ids))->orderBy('year')->orderBy('month')->get(),
                'months' => (new BranchPerformance($ids, $fromYm, $toYm))->byMonth()],
            'expenses' => ['payments' => $inRange(Payment::allBranches()->whereIn('branch_id', $ids))
                    ->when($f['category'] ?? null, fn ($q, $c) => $q->where('category', $c))->orderBy('year')->orderBy('month')->get(),
                // Old Food records (before they moved into Lunch expenses) count as Lunch.
                'food' => ($f['category'] ?? 'lunch') !== 'lunch' ? collect() : $inRange(Food::allBranches()->whereIn('branch_id', $ids))->get()],
            'lunch' => ['days' => LunchDay::allBranches()->whereIn('branch_id', $ids)
                ->whereBetween('date', [$from.'-01', \Carbon\Carbon::createFromFormat('Y-m', $to)->endOfMonth()->toDateString()])->orderBy('date')->get()],
            'transport' => ['payments' => $inRange(Payment::allBranches()->whereIn('branch_id', $ids))->where('category', 'transport')->orderBy('year')->orderBy('month')->get()],
            'payroll' => ['salaries' => $inRange(Salary::allBranches()->with('user')->whereIn('branch_id', $ids))
                ->when(($f['status'] ?? null) === 'paid', fn ($q) => $q->whereNotNull('paid_at'))
                ->when(($f['status'] ?? null) === 'unpaid', fn ($q) => $q->whereNull('paid_at'))
                ->orderBy('year_month')->get()],
        };

        if ($type === 'billing') {
            $data['byService'] = $this->byService($data['accounts']);
        }

        return view('report.index', $data + [
            'type' => $type, 'from' => $from, 'to' => $to, 'filters' => $f,
            'branches' => $branches, 'branchId' => $branchId, 'canChoose' => $user->isSuperadmin(),
        ]);
    }

    /** The bills listed, added up per service: billed, paid and not paid yet, and on how many bills. */
    private function byService($accounts): array
    {
        $rows = [];
        foreach ($accounts as $a) {
            foreach (FeeBreakdown::services($a) as $service => $amount) {
                $rows[$service] ??= ['bills' => 0, 'billed' => 0.0, 'paid' => 0.0];
                $rows[$service]['bills']++;
                $rows[$service]['billed'] += $amount;
                $rows[$service]['paid'] += $a->paid ? $amount : 0;
            }
        }

        return array_filter(array_replace(array_fill_keys(array_keys(FeeBreakdown::SERVICES), null), $rows));
    }

    /**
     * Income statement: money in (fees collected, other income) minus money out (salaries, food, each
     * expense category) = net profit, one column per month and a total. One month alone is shown next
     * to the month before, with the change. Every expense line is listed, so nothing hides in one total.
     */
    private function summary(array $ids, int $fromYm, int $toYm, bool $perBranch): array
    {
        $single = $fromYm === $toYm;
        $start = $single ? ($fromYm % 100 === 1 ? $fromYm - 89 : $fromYm - 1) : $fromYm;
        $perf = new BranchPerformance($ids, $start, $toYm);
        $months = $perf->byMonth();

        // Expense categories per month (salaries are counted from payroll, not twice).
        $cats = [];
        Payment::allBranches()->whereIn('branch_id', $ids)
            ->whereRaw('CAST(year AS UNSIGNED) * 100 + CAST(month AS UNSIGNED) BETWEEN ? AND ?', [$start, $toYm])
            ->where(fn ($q) => $q->whereNull('source_type')->orWhere('source_type', '!=', Salary::class))
            ->groupBy('category', 'year', 'month')->selectRaw('category, year, month, SUM(amount) as total')->get()
            ->each(function ($r) use (&$cats) {
                $cat = $r->category === 'driver' ? 'transport' : ($r->category ?: 'other');
                $ym = (int) $r->year * 100 + (int) $r->month;
                $cats[$cat][$ym] = ($cats[$cat][$ym] ?? 0) + (float) $r->total;
            });
        // Old Food records (before they moved into Lunch expenses) count as Lunch, not a line of their own.
        foreach ($months as $ym => $m) {
            if ($m['food']) {
                $cats['lunch'][$ym] = ($cats['lunch'][$ym] ?? 0) + $m['food'];
            }
        }
        $order = array_keys(Payment::CATEGORIES + Payment::OLD_CATEGORIES);
        uksort($cats, fn ($a, $b) => array_search($a, $order) <=> array_search($b, $order));

        return [
            'single' => $single, 'months' => $months, 'cats' => $cats,
            'total' => $single ? $months[$toYm] : $perf->total(),
            'byBranch' => $perBranch ? (new BranchPerformance($ids, $fromYm, $toYm))->byBranch() : collect(),
        ];
    }
}
