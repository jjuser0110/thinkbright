<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\ExtraReceived;
use App\Support\BankLedger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Other income: room rent, hall rental... Counted in the month it was received; can cover several months. */
class ExtraReceivedController extends Controller
{
    public function index(Request $request)
    {
        // The boss can switch branch right here (same as the top bar).
        if (\App\Support\BranchContext::canChoose() && $request->filled('branch')) {
            \App\Support\BranchContext::select($request->query('branch') === 'all' ? null : \App\Models\Branch::findOrFail((int) $request->query('branch'))->id);
        }
        $ym = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m');
        [$year, $month] = array_map('intval', explode('-', $ym));
        $rows = ExtraReceived::with('branch')->where('year', (string) $year)->whereIn('month', [(string) $month, sprintf('%02d', $month)])
            ->orderByDesc('received_date')->orderByDesc('id')->get();
        foreach ($rows as $r) {
            $r->bank_tx = BankLedger::for($r);
        }

        return view('extra_received.index', [
            'ym' => $ym, 'rows' => $rows,
            'byCategory' => $rows->groupBy(fn ($r) => $r->categoryLabel())->map->sum('amount')->sortDesc(),
        ]);
    }

    public function create(Request $request)
    {
        // "Same again": copy a previous entry (next payment of the same renter).
        $copy = $request->query('copy') ? ExtraReceived::find($request->query('copy')) : null;
        if ($copy) {
            $copy = $copy->replicate(['received_date', 'month', 'year']);
            $months = $copy->covers_from ? Carbon::parse($copy->covers_from.'-01')->diffInMonths(Carbon::parse(($copy->covers_to ?: $copy->covers_from).'-01')) + 1 : 1;
            if ($copy->covers_from) {
                $copy->covers_from = Carbon::parse(($copy->covers_to ?: $copy->covers_from).'-01')->addMonthNoOverflow()->format('Y-m');
                $copy->covers_to = Carbon::parse($copy->covers_from.'-01')->addMonthsNoOverflow((int) $months - 1)->format('Y-m');
            }
            $copy->bank_account_id = BankLedger::for(ExtraReceived::find($request->query('copy')))?->bank_account_id;
        }

        return view('extra_received.create', ['extra_received' => null, 'copy' => $copy, 'accounts' => $this->accounts()]);
    }

    public function store(Request $request)
    {
        $income = new ExtraReceived();
        $this->save($request, $income);

        return redirect()->route('extra_received.index', ['month' => $income->received_date->format('Y-m')])->with('success', __('Income saved.'));
    }

    public function edit(ExtraReceived $extra_received)
    {
        $extra_received->bank_account_id = BankLedger::for($extra_received)?->bank_account_id;

        return view('extra_received.create', ['extra_received' => $extra_received, 'copy' => null, 'accounts' => $this->accounts()->where('branch_id', $extra_received->branch_id)]);
    }

    public function update(Request $request, ExtraReceived $extra_received)
    {
        $this->save($request, $extra_received);

        return redirect()->route('extra_received.index', ['month' => $extra_received->received_date->format('Y-m')])->with('success', __('Income saved.'));
    }

    public function destroy(ExtraReceived $extra_received)
    {
        BankLedger::remove($extra_received);
        $extra_received->delete();

        return redirect()->route('extra_received.index')->with('success', __('Income deleted.'));
    }

    private function accounts()
    {
        // The boss picks the branch on the form: the page shows the accounts of the branch picked.
        return (\App\Support\BranchContext::canChoose() ? BankAccount::allBranches() : BankAccount::query())->with('bank')->orderBy('account_name')->get();
    }

    private function save(Request $request, ExtraReceived $income): void
    {
        // Money of one branch goes into an account of that branch only.
        $branchId = $income->exists ? $income->branch_id : \App\Support\BranchContext::forNewRecord();
        $data = $request->validate([
            'received_date' => ['required', 'date'],
            'payer' => ['nullable', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:60'],
            'covers_from' => ['nullable', 'date_format:Y-m'],
            'covers_to' => ['nullable', 'date_format:Y-m', 'after_or_equal:covers_from'],
            'amount' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'],
            'bank_account_id' => ['nullable', 'integer', Rule::exists('bank_accounts', 'id')->where('branch_id', $branchId)->whereNull('deleted_at')],
        ], ['bank_account_id.exists' => __('Choose a bank account of the same branch.')]);
        $date = Carbon::parse($data['received_date']);
        if (empty($data['covers_from'])) {
            $data['covers_to'] = null;
        }
        $income->fill($data + ['month' => $date->format('m'), 'year' => $date->format('Y')]);
        $income->save();

        // Paid into a bank account: one money-in entry linked to this income (cash: none).
        if (! empty($data['bank_account_id']) && $income->amount > 0) {
            BankLedger::credit($income, (int) $data['bank_account_id'], (float) $income->amount, $date->toDateString(),
                trim(($income->payer ? $income->payer.': ' : '').$income->title));
        } else {
            BankLedger::remove($income);
        }
    }
}
