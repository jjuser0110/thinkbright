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
        $payment = Payment::with('branch')->get();
        
        return view('payment.index')->with('payment',$payment);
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
        
        return redirect()->route('payment.index');
    }

    public function edit(Payment $payment)
    {
        $payment->month_year=Carbon::parse($payment->year."-".$payment->month)->format('Y-m');
        return view('payment.create')->with('payment',$payment);
    }

    public function update(Request $request, Payment $payment)
    {
        $array = explode("-",$request->month_year);
        $request->merge(['month'=>$array[1],'year'=>$array[0]]);
        $payment->update($request->only('month', 'year', 'title', 'description', 'amount') + ['category' => $this->category($request, $payment->category)]);
        $this->syncBank($request, $payment);
        
        return redirect()->route('payment.index');
    }

    public function destroy(Payment $payment)
    {
        \App\Support\BankLedger::remove($payment);
        $payment->delete();

        return redirect()->route('payment.index');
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
