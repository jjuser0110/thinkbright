<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\LunchSettlement;
use App\Support\BranchContext;
use App\Support\LunchCaterer;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** "Pay caterer" on the Expenses page, Lunch tab: pays a branch's unpaid lunches up to a date. */
class LunchSettlementController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'up_to' => ['required', 'date', 'before_or_equal:today'],
            'paid_on' => ['required', 'date'],
            'bank_account_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        // Only the branch being viewed (the superadmin may be viewing all of them).
        $viewing = BranchContext::filterId();
        abort_if($viewing !== null && $viewing !== (int) $data['branch_id'], 404);
        $branch = Branch::findOrFail((int) $data['branch_id']);

        $bank = (int) ($data['bank_account_id'] ?? 0) ?: null;
        if ($bank && ! BankAccount::ofBranch($branch->id)->whereKey($bank)->exists()) {
            return back()->with('error', __('Bank account not found'));
        }
        $settlement = LunchCaterer::pay($branch, Carbon::parse($data['up_to'])->toDateString(), Carbon::parse($data['paid_on'])->toDateString(), $bank, $data['note'] ?? null);
        if (! $settlement) {
            return back()->with('error', __('No unpaid lunches up to this date.'));
        }

        return redirect()->route('payment.index', ['month' => $settlement->ym(), 'tab' => 'lunch'])
            ->with('success', __('Caterer paid: RM :amount.', ['amount' => number_format((float) $settlement->amount, 2)]));
    }

    public function destroy(LunchSettlement $lunchSettlement)
    {
        LunchCaterer::undo($lunchSettlement);

        return redirect()->route('payment.index', ['month' => $lunchSettlement->ym(), 'tab' => 'lunch'])->with('success', __('Caterer payment removed.'));
    }
}
