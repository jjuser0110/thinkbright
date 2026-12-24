<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Spatie\Browsershot\Browsershot;
use Illuminate\Http\Request;
use App\Models\Payment;
use Carbon\Carbon;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        // The boss can switch branch right here (same as the top bar).
        if (\App\Support\BranchContext::canChoose() && $request->filled('branch')) {
            \App\Support\BranchContext::select($request->query('branch') === 'all' ? null : \App\Models\Branch::findOrFail((int) $request->query('branch'))->id);
        }
        \App\Support\LunchList::autoFill();
        $ym = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m');
        [$year, $month] = array_map('intval', explode('-', $ym));
        $all = Payment::with('branch')->where('year', (string) $year)->whereIn('month', [(string) $month, sprintf('%02d', $month)])->orderByDesc('id')->get();

        // Bank entry of each expense (a paid salary keeps its entry on the salary itself).
        $tx = \App\Models\Transaction::with('bankAccount.bank')->where(function ($q) use ($all) {
            $q->where(fn ($w) => $w->where('source_type', Payment::class)->whereIn('source_id', $all->pluck('id')))
              ->orWhere(fn ($w) => $w->where('source_type', \App\Models\Salary::class)->whereIn('source_id', $all->where('source_type', \App\Models\Salary::class)->pluck('source_id')));
        })->get();
        foreach ($all as $p) {
            $t = $p->source_type === \App\Models\Salary::class
                ? $tx->first(fn ($t) => $t->source_type === \App\Models\Salary::class && $t->source_id == $p->source_id)
                : $tx->first(fn ($t) => $t->source_type === Payment::class && $t->source_id == $p->id);
            $p->bank_tx = $t;
        }

        // Regular expenses due this month, with the expense already recorded for each (if any).
        $regular = ! \Illuminate\Support\Facades\Schema::hasTable('recurring_expenses') ? collect() : \App\Models\RecurringExpense::with(['branch'])->orderBy('title')->get()->filter->isDue($ym)->values()
            ->each(fn ($r) => $r->recorded = $all->firstWhere('recurring_expense_id', $r->id));

        $tab = array_key_exists((string) $request->query('tab'), Payment::TABS) ? $request->query('tab') : 'all';

        // Lunches: paid by a caterer payment (settlement), from the bank on their own, or still unpaid.
        $lunches = \App\Support\LunchCaterer::withDates($all->where('category', 'lunch'));
        $settled = $this->settlements($lunches, $ym);
        $start = \App\Support\LunchCaterer::start();
        $lunches->each(function ($p) use ($settled, $start) {
            $p->settlement = $settled->get($p->lunch_settlement_id);
            $p->unpaid = ! $p->settlement && ! $p->bank_tx && $p->lunch_date->toDateString() >= $start;
        });

        // Lunches paid together are listed as one row (the days stay inside it).
        $payment = $tab === 'all' ? $all : $all->filter(fn ($p) => $p->tab() === $tab);
        $paid = $payment->filter(fn ($p) => $p->settlement);

        return view('payment.index', [
            'caterer' => $tab === 'lunch' ? $this->caterer() : collect(),
            'settlements' => $settled,
            'ym' => $ym, 'tab' => $tab, 'all' => $all, 'regular' => $regular,
            'payment' => $payment,
            'rows' => $payment->reject(fn ($p) => $p->settlement),
            'lunchPaid' => $this->lunchPaid($paid),
            'byCategory' => $all->groupBy(fn ($p) => $p->categoryLabel())->map->sum('amount')->sortDesc(),
        ]);
    }

    /** The caterer payments of a month (lunches of it, up to a day in it, or paid in it), newest first, by id. */
    private function settlements($lunches, string $ym)
    {
        if (! \App\Support\LunchCaterer::ready()) {
            return collect();
        }
        $month = [$ym.'-01', Carbon::parse($ym.'-01')->endOfMonth()->toDateString()];

        return \App\Models\LunchSettlement::with(['branch', 'bankAccount.bank', 'payments'])
            ->where(fn ($q) => $q->whereIn('id', $lunches->pluck('lunch_settlement_id')->filter()->unique())->orWhereBetween('up_to', $month)->orWhereBetween('paid_on', $month))
            ->orderByDesc('up_to')->orderByDesc('id')->get()->keyBy('id')
            ->each(function ($s) {
                $list = \App\Support\LunchCaterer::withDates($s->payments);
                $s->range = $list->isEmpty() ? $s->up_to->format('j M Y') : \App\Support\LunchCaterer::range($list);
            });
    }

    /** One row per caterer payment, with this month's lunches only; "diff" is what changed in all its lunches since paying. */
    private function lunchPaid($lunches)
    {
        return $lunches->groupBy('lunch_settlement_id')->map(function ($list) {
            $paid = $list->first()->settlement;

            return ['branch' => $list->first()->branch, 'paid' => $paid, 'days' => $list->sortBy('lunch_date')->values(),
                'count' => \App\Support\LunchCaterer::days($list), 'amount' => $list->sum('amount'), 'range' => \App\Support\LunchCaterer::range($list),
                'diff' => round((float) $paid->payments->sum('amount') - (float) $paid->amount, 2)];
        })->values();
    }

    /** One row per branch with unpaid lunches up to today (any month), for "Pay caterer". */
    private function caterer()
    {
        $unpaid = \App\Support\LunchCaterer::unpaid(today()->toDateString())->groupBy('branch_id')->sortKeys()
            ->filter(fn ($list) => \App\Support\LunchCaterer::sum($list));
        $branches = \App\Models\Branch::whereIn('id', $unpaid->keys())->get()->keyBy('id');
        $accounts = \App\Models\BankAccount::with('bank')->orderBy('account_name')->get();

        return $unpaid->map(fn ($list, $id) => \App\Support\LunchCaterer::sum($list) + ['branch_id' => $id, 'branch' => $branches->get($id),
            'accounts' => $accounts->where('branch_id', $id),
            'byDay' => $list->groupBy(fn ($p) => $p->lunch_date->toDateString())->map(fn ($day) => round((float) $day->sum('amount'), 2))]);
    }

    public function create()
    {
        return view('payment.create');
    }

    public function store(Request $request)
    {
        $this->check($request);
        $array = explode("-",$request->month_year);
        $request->merge(['month'=>$array[1],'year'=>$array[0]]);
        $payment = Payment::create($request->only('month', 'year', 'title', 'description', 'amount') + ['category' => $this->category($request)]);
        $this->syncBank($request, $payment);
        
        return redirect()->route('payment.index')->with('success', __('Expense saved.'));
    }

    public function edit(Payment $payment)
    {
        if ($payment->isAuto()) {
            // Change it on its own page (a salary for an admin: no page, back to the list).
            return ($page = $payment->sourcePage()) ? redirect($page[1]) : redirect()->route('payment.index');
        }
        $payment->month_year=Carbon::parse($payment->year."-".$payment->month)->format('Y-m');
        return view('payment.create')->with('payment',$payment);
    }

    public function update(Request $request, Payment $payment)
    {
        abort_if($payment->isAuto(), 403);
        $this->check($request);
        $array = explode("-",$request->month_year);
        $request->merge(['month'=>$array[1],'year'=>$array[0]]);
        $payment->update($request->only('month', 'year', 'title', 'description', 'amount') + ['category' => $this->category($request, $payment->category)]);
        $this->syncBank($request, $payment);
        
        return redirect()->route('payment.index')->with('success', __('Expense saved.'));
    }

    public function destroy(Payment $payment)
    {
        abort_if($payment->isAuto(), 403);
        \App\Support\BankLedger::remove($payment);
        $payment->delete();

        return redirect()->route('payment.index')->with('success', __('Expense deleted.'));
    }

    /** Month, title and amount are needed to save an expense. */
    private function check(Request $request): void
    {
        $request->validate([
            'month_year' => ['required', 'date_format:Y-m'],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0'],
            'paid_date' => ['nullable', 'date'],
        ], [], ['month_year' => __('Month'), 'title' => __('Title'), 'amount' => __('Amount'), 'paid_date' => __('Paid on')]);
    }

    /** Expense category from the form; unknown or missing keeps the current one (default Other). */
    private function category(Request $request, ?string $current = null): string
    {
        $category = $request->input('category');

        return array_key_exists((string) $category, Payment::CATEGORIES) ? $category : ($current ?: 'other');
    }

    /**
     * Paid from a bank account (optional "bank_account_id"): one debit linked to this expense.
     * An empty value removes the link; a missing field leaves it as it is.
     */
    private function syncBank(Request $request, Payment $payment): void
    {
        // Expenses made from a salary or a lunch day keep their own bank record; a lunch paid with the caterer is paid already.
        if ($payment->source_type || $payment->lunch_settlement_id) {
            return;
        }
        if (! $request->has('bank_account_id')) {
            if ($transaction = \App\Support\BankLedger::for($payment)) {
                \App\Support\BankLedger::debit($payment, $transaction->bank_account_id, (float) $payment->amount, $transaction->date, $payment->title);
            }

            return;
        }
        $accountId = (int) $request->input('bank_account_id');
        if ($accountId && \App\Models\BankAccount::whereKey($accountId)->exists()) {
            $date = $request->input('paid_date') ?: now()->toDateString();
            \App\Support\BankLedger::debit($payment, $accountId, (float) $payment->amount, $date, $payment->title);
        } else {
            \App\Support\BankLedger::remove($payment);
        }
    }
}
