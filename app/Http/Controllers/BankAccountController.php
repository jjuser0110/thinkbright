<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Transaction;
use Illuminate\Http\Request;

class BankAccountController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $bankAccounts = BankAccount::with(['branch', 'bank'])->get();
        return view('bank_account.index', compact('bankAccounts'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $banks = Bank::all();
        return view('bank_account.create', compact('banks'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $data = $this->validated($request) + $request->validate(['capital' => ['required', 'numeric', 'min:0', 'max:9999999999']]);
        $bankAccount = BankAccount::create($data + ['amount' => $data['capital']]);

        if ($bankAccount->capital > 0) {
            $transaction = $bankAccount->transactions()->create([
                'date'          => now(),
                'type'          => 'capital',
                'description'   => 'Capital',
                'amount'        => $bankAccount->capital,
            ]);
        }

        return redirect()->route('bank_account.index')->with('success', __('Bank account saved.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'bank_id' => ['required', 'integer', 'exists:banks,id'],
            'account_name' => ['required', 'string', 'max:255'],
            'account_no' => ['required', 'string', 'max:50'],
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\BankAccount  $bankAccount
     * @return \Illuminate\Http\Response
     */
    public function show(BankAccount $bankAccount)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\BankAccount  $bankAccount
     * @return \Illuminate\Http\Response
     */
    public function edit(BankAccount $bankAccount)
    {
        $banks = Bank::all();
        return view('bank_account.create', compact('bankAccount', 'banks'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\BankAccount  $bankAccount
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, BankAccount $bankAccount)
    {
        $bankAccount->update($this->validated($request));   // the capital and the balance come from the transactions

        return redirect()->route('bank_account.index')->with('success', __('Bank account saved.'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\BankAccount  $bankAccount
     * @return \Illuminate\Http\Response
     */
    public function destroy(BankAccount $bankAccount)
    {
        // Only its opening capital: made by mistake. With other money in or out, the records need it.
        if ($bankAccount->transactions()->where('type', '!=', 'capital')->exists()) {
            return back()->with('error', __('This bank account has money in or out recorded, so it cannot be deleted.'));
        }
        $bankAccount->delete();

        return redirect()->route('bank_account.index')->with('success', __('Bank account deleted.'));
    }
}
