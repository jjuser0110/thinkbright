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
        $regular = ! \Illuminate\Support\Facades\Schema::hasTable('recurring_expenses') ? collect() : \App\Models\RecurringExpense::with(['branch'])->orderBy('day')->orderBy('title')->get()->filter->isDue($ym)->values()
            ->each(fn ($r) => $r->recorded = $all->firstWhere('recurring_expense_id', $r->id));

        $tab = array_key_exists((string) $request->query('tab'), Payment::TABS) ? $request->query('tab') : 'all';

        return view('payment.index', [
            'ym' => $ym, 'tab' => $tab, 'all' => $all, 'regular' => $regular,
            'payment' => $tab === 'all' ? $all : $all->filter(fn ($p) => $p->tab() === $tab),
            'byCategory' => $all->groupBy(fn ($p) => $p->categoryLabel())->map->sum('amount')->sortDesc(),
        ]);
    }

    public function create()
    {
        return view('payment.create');
    }

    public function store(Request $request)
    {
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
        // Expenses made from a salary or a lunch day keep their own bank record.
        if ($payment->source_type) {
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
