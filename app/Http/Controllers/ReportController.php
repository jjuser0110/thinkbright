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
        'income' => 'Income & extra earnings',
        'expenses' => 'Expenses',
        'lunch' => 'Lunch',
        'transport' => 'Transport',
        'payroll' => 'Payroll',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $f = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', array_keys(self::TYPES))],
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m', 'after_or_equal:from'],
            'branch' => ['nullable', 'integer'],
            'category' => ['nullable', 'in:'.implode(',', array_keys(Payment::CATEGORIES))],
            'status' => ['nullable', 'in:paid,unpaid'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $type = $f['type'] ?? 'summary';
        $from = $f['from'] ?? now()->format('Y-m');
        $to = $f['to'] ?? $from;
        [$fromYm, $toYm] = [(int) str_replace('-', '', $from), (int) str_replace('-', '', $to)];

        $branches = $user->isSuperadmin() ? Branch::orderBy('name')->get() : Branch::whereKey($user->branch_id)->get();
        $branchId = $user->isSuperadmin() ? ($f['branch'] ?? null) : $user->branch_id;
        $ids = $branchId ? [$branchId] : $branches->pluck('id')->all();

        $ym = fn (string $t = '') => "CAST({$t}year AS UNSIGNED) * 100 + CAST({$t}month AS UNSIGNED)";
        $inRange = fn ($q, string $t = '') => $q->whereRaw($ym($t).' BETWEEN ? AND ?', [$fromYm, $toYm]);

        $data = match ($type) {
            'summary' => ['months' => ($p = new BranchPerformance($ids, $fromYm, $toYm))->byMonth(), 'total' => $p->total(),
                'byCategory' => $inRange(Payment::allBranches()->whereIn('branch_id', $ids))
                    ->where(fn ($q) => $q->whereNull('source_type')->orWhere('source_type', '!=', Salary::class))->groupBy('category')
                    ->selectRaw('category, SUM(amount) as total')->pluck('total', 'category')],
            'billing' => ['accounts' => Account::allBranches()->with(['student', 'month'])->whereIn('accounts.branch_id', $ids)
                    ->join('account_months as m', 'm.id', '=', 'accounts.account_month_id')->whereNull('m.deleted_at')->where('m.is_active', 1)
                    ->whereRaw($ym('m.').' BETWEEN ? AND ?', [$fromYm, $toYm])
                    ->when(($f['status'] ?? null) === 'paid', fn ($q) => $q->whereNotNull('accounts.paid'))
                    ->when(($f['status'] ?? null) === 'unpaid', fn ($q) => $q->whereNull('accounts.paid')->where('accounts.total', '>', 0))
                    ->when($f['q'] ?? null, fn ($q, $s) => $q->whereHas('student', fn ($w) => $w->allBranches()->where('name', 'like', '%'.$s.'%')))
                    ->orderBy('m.year')->orderBy('m.month')->select('accounts.*')->get(),
                'months' => $inRange(AccountMonth::allBranches()->whereIn('branch_id', $ids)->where('is_active', 1))->get()],
            'income' => ['extra' => $inRange(ExtraReceived::allBranches()->whereIn('branch_id', $ids))->orderBy('year')->orderBy('month')->get(),
                'months' => (new BranchPerformance($ids, $fromYm, $toYm))->byMonth()],
            'expenses' => ['payments' => $inRange(Payment::allBranches()->whereIn('branch_id', $ids))
                    ->when($f['category'] ?? null, fn ($q, $c) => $q->where('category', $c))->orderBy('year')->orderBy('month')->get(),
                'food' => ($f['category'] ?? null) ? collect() : $inRange(Food::allBranches()->whereIn('branch_id', $ids))->get()],
            'lunch' => ['days' => LunchDay::allBranches()->whereIn('branch_id', $ids)
                ->whereBetween('date', [$from.'-01', \Carbon\Carbon::createFromFormat('Y-m', $to)->endOfMonth()->toDateString()])->orderBy('date')->get()],
            'transport' => ['payments' => $inRange(Payment::allBranches()->whereIn('branch_id', $ids))->whereIn('category', ['transport', 'driver'])->orderBy('year')->orderBy('month')->get()],
            'payroll' => ['salaries' => $inRange(Salary::allBranches()->with('user')->whereIn('branch_id', $ids))
                ->when(($f['status'] ?? null) === 'paid', fn ($q) => $q->whereNotNull('paid_at'))
                ->when(($f['status'] ?? null) === 'unpaid', fn ($q) => $q->whereNull('paid_at'))
                ->orderBy('year_month')->get()],
        };

        return view('report.index', $data + [
            'type' => $type, 'from' => $from, 'to' => $to, 'filters' => $f,
            'branches' => $branches, 'branchId' => $branchId, 'canChoose' => $user->isSuperadmin(),
        ]);
    }
}
