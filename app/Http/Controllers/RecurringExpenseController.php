<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\RecurringExpense;
use App\Support\BankLedger;
use Illuminate\Http\Request;

/** Regular expenses: set them up here; each month they are confirmed (or skipped) on the Expenses page. */
class RecurringExpenseController extends Controller
{
    public function index(Request $request)
    {
        // The boss can switch branch right here (same as the top bar).
        if (\App\Support\BranchContext::canChoose() && $request->filled('branch')) {
            \App\Support\BranchContext::select($request->query('branch') === 'all' ? null : \App\Models\Branch::findOrFail((int) $request->query('branch'))->id);
        }
        $items = RecurringExpense::with(['bankAccount.bank', 'branch'])->orderByDesc('is_active')->orderBy('category')->orderBy('title')->get();

        return view('recurring_expense.index', ['items' => $items]);
    }

    public function create()
    {
        return view('recurring_expense.form', ['item' => new RecurringExpense(['every_months' => 1, 'day' => 1, 'start_ym' => now()->format('Y-m'), 'is_active' => true, 'category' => 'rent'])]);
    }

    public function store(Request $request)
    {
        RecurringExpense::create($this->validated($request));

        return redirect()->route('recurring_expense.index')->with('success', __('Saved.'));
    }

    public function edit(RecurringExpense $recurringExpense)
    {
        return view('recurring_expense.form', ['item' => $recurringExpense]);
    }

    public function update(Request $request, RecurringExpense $recurringExpense)
    {
        $recurringExpense->update($this->validated($request));

        return redirect()->route('recurring_expense.index')->with('success', __('Saved.'));
    }

    /** Stops it from now on; expenses already recorded stay. */
    public function destroy(RecurringExpense $recurringExpense)
    {
        $recurringExpense->delete();

        return redirect()->route('recurring_expense.index')->with('success', __('Removed. Expenses already recorded stay.'));
    }

    /** Record this month's expense: amount, date and bank can differ from the usual ones. */
    public function pay(Request $request, RecurringExpense $recurringExpense)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_date' => ['required', 'date'],
            'bank_account_id' => ['nullable', 'integer'],
        ]);
        if ($recurringExpense->paymentFor($data['month'])) {
            return back()->with('error', __('Already recorded for this month.'));
        }
        [$y, $m] = explode('-', $data['month']);
        $payment = new Payment(['month' => $m, 'year' => $y, 'title' => $recurringExpense->title, 'description' => $recurringExpense->description,
            'amount' => $data['amount'], 'category' => $recurringExpense->category]);
        $payment->recurring_expense_id = $recurringExpense->id;
        $payment->branch_id = $recurringExpense->branch_id;
        $payment->save();
        $bank = (int) ($data['bank_account_id'] ?? 0);
        if ($bank && \App\Models\BankAccount::whereKey($bank)->exists()) {
            BankLedger::debit($payment, $bank, (float) $payment->amount, $data['paid_date'], $payment->title);
        }

        return redirect()->route('payment.index', ['month' => $data['month']])->with('success', __(':name recorded.', ['name' => $recurringExpense->title]));
    }

    public function skip(Request $request, RecurringExpense $recurringExpense)
    {
        $ym = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        $recurringExpense->skipped = array_values(array_unique(array_merge($recurringExpense->skipped ?? [], [$ym])));
        $recurringExpense->save();

        return redirect()->route('payment.index', ['month' => $ym]);
    }

    public function unskip(Request $request, RecurringExpense $recurringExpense)
    {
        $ym = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        $recurringExpense->skipped = array_values(array_diff($recurringExpense->skipped ?? [], [$ym]));
        $recurringExpense->save();

        return redirect()->route('payment.index', ['month' => $ym]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:'.implode(',', array_keys(Payment::CATEGORIES))],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'amount_varies' => ['nullable', 'boolean'],
            'bank_account_id' => ['nullable', 'integer'],
            'day' => ['required', 'integer', 'between:1,31'],
            'every_months' => ['required', 'integer', 'between:1,12'],
            'start_ym' => ['required', 'date_format:Y-m'],
            'end_ym' => ['nullable', 'date_format:Y-m', 'after_or_equal:start_ym'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['amount_varies'] = $request->boolean('amount_varies');
        $data['is_active'] = $request->boolean('is_active');
        $data['bank_account_id'] = ($data['bank_account_id'] ?? null) ?: null;

        return $data;
    }
}
